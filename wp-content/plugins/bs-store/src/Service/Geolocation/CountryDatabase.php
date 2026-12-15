<?php
/**
 * The IP → country database file: where it is kept, installing an uploaded or downloaded copy, and what it is.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

use BlazingSun\Store\Service\Configuration;

/**
 * Two places, as thirty bees' MaxMind module and its DB-IP fallback:
 * - MaxMind GeoLite2 (City or Country; uploaded, downloaded with the owner's MaxMind account, or put there by FTP):
 *   always wp-content/uploads/bs-store-private/geoip/GeoLite2-City.mmdb (MAXMIND_FILE), a fixed and documented path.
 * - DB-IP "IP to Country Lite" (no account needed): the same folder under a random name (BS_GEOLOCATION_DB_FILE).
 * The MaxMind file wins when it opens as a country or city database; a broken one (half an FTP upload) is logged and
 * the DB-IP file is used. Installing one kind removes the other, so the owner's last choice is the one in use.
 * The folder is closed to the web by the nginx location and a deny-all .htaccess (the GeoLite2 licence forbids
 * publishing the file). Accepted: a MaxMind DB file (.mmdb), gzip-compressed (.mmdb.gz), or inside a .tar / .tar.gz /
 * .tgz archive as MaxMind ships it.
 */
final class CountryDatabase {

	/** DB-IP's free monthly file (CC BY 4.0, attribution required). */
	public const DOWNLOAD_URL = 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz';

	/** Setting holding the DB-IP file name. */
	public const SETTING = 'BS_GEOLOCATION_DB_FILE';

	/** Fixed name of the MaxMind file (the place for an FTP upload). */
	public const MAXMIND_FILE = 'GeoLite2-City.mmdb';

	/** Largest file accepted after decompression (GeoLite2 City is ~60 MB, the country files ~8 MB). */
	private const MAX_BYTES = 268435456;

	/** Bytes copied per step while decompressing. */
	private const CHUNK = 1048576;

	/** Opened reader, false when none could be opened. */
	private MmdbReader|false|null $reader = null;

	/** File the reader was opened from. */
	private string $active = '';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 * @param string        $folder Folder of the file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $folder
	) {}

	/**
	 * The database in the uploads folder of this site.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function wordpress( Configuration $config ): self {
		return new self( $config, wp_upload_dir()['basedir'] . '/bs-store-private/geoip' );
	}

	/**
	 * Full path of the MaxMind file (whether or not it exists).
	 */
	public function maxmind_path(): string {
		return $this->folder . '/' . self::MAXMIND_FILE;
	}

	/**
	 * Full path of the file in use, '' when there is none.
	 */
	public function path(): string {
		$this->reader();

		return $this->active;
	}

	/**
	 * Reader of the file in use, null when there is none or it is broken.
	 */
	public function reader(): ?MmdbReader {
		if ( null === $this->reader ) {
			$this->reader = false;
			$this->active = '';
			foreach ( array( $this->maxmind_path(), $this->dbip_path() ) as $path ) {
				$reader = '' !== $path && is_file( $path ) ? self::open( $path ) : null;
				if ( null !== $reader ) {
					$this->reader = $reader;
					$this->active = $path;
					break;
				}
			}
		}

		return false === $this->reader ? null : $this->reader;
	}

	/**
	 * What the file in use is: type, vendor (dbip | maxmind | ''), build time, size in bytes, path, description,
	 * search tree nodes ("records" in thirty bees); null when none.
	 *
	 * @return array{type:string,vendor:string,built:int,bytes:int,path:string,description:string,nodes:int}|null
	 */
	public function info(): ?array {
		$reader = $this->reader();
		if ( null === $reader ) {
			return null;
		}
		$meta = $reader->metadata();

		return array(
			'type'        => $meta['database_type'],
			'vendor'      => self::vendor( $meta['database_type'] ),
			'built'       => $meta['build_epoch'],
			'bytes'       => (int) filesize( $this->active ),
			'path'        => $this->active,
			'description' => $meta['description'],
			'nodes'       => $meta['node_count'],
		);
	}

	/**
	 * Vendor of a database type (for the attribution their licences require).
	 *
	 * @param string $type database_type from the metadata.
	 */
	public static function vendor( string $type ): string {
		if ( str_starts_with( strtolower( $type ), 'dbip' ) ) {
			return 'dbip';
		}

		return str_starts_with( strtolower( $type ), 'geolite' ) || str_starts_with( strtolower( $type ), 'geoip' ) ? 'maxmind' : '';
	}

	/**
	 * Downloads a GeoLite2 database with the owner's MaxMind account and installs it.
	 *
	 * @param string $account Account ID.
	 * @param string $key     Licence key.
	 * @param string $edition GeoLite2-City or GeoLite2-Country.
	 * @return string '' when installed; credentials (missing or malformed), denied (MaxMind refused them), failed.
	 */
	public function download_maxmind( string $account, string $key, string $edition ): string {
		$request = MaxMindDownload::request( $account, $key, $edition );
		if ( null === $request ) {
			return 'credentials';
		}
		$file     = wp_tempnam( 'bs-store-maxmind' );
		$response = wp_remote_get( $request['url'], $request['args'] + array( 'filename' => $file ) );
		$status   = is_wp_error( $response ) ? 'failed' : MaxMindDownload::outcome( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_header( $response, 'location' ) );
		if ( 'follow' === $status ) {
			$response = wp_remote_get( (string) wp_remote_retrieve_header( $response, 'location' ), MaxMindDownload::follow_args() + array( 'filename' => $file ) );
			$status   = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ? 'done' : 'failed';
		}
		$result = 'done' === $status ? ( $this->install( $file ) ? '' : 'failed' ) : $status;
		wp_delete_file( $file );
		if ( '' !== $result ) {
			$why = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response );
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed download must leave a trace.
			error_log( '[bs-store] Geolocation: downloading ' . $edition . ' from MaxMind failed (' . $result . ', ' . $why . ').' );
		}

		return $result;
	}

	/**
	 * Downloads DB-IP's file of this month (or of last month, before this month's is out) and installs it.
	 *
	 * @param int $now Current Unix time.
	 */
	public function download( int $now ): bool {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$month = (int) gmdate( 'n', $now );
		$year  = (int) gmdate( 'Y', $now );
		$tries = array( sprintf( '%04d-%02d', $year, $month ), 1 === $month ? sprintf( '%04d-12', $year - 1 ) : sprintf( '%04d-%02d', $year, $month - 1 ) );
		foreach ( $tries as $release ) {
			$file = download_url( sprintf( self::DOWNLOAD_URL, $release ), 300 );
			if ( is_wp_error( $file ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed download must leave a trace.
				error_log( '[bs-store] Geolocation: downloading the DB-IP database ' . $release . ' failed: ' . $file->get_error_message() );
				continue;
			}
			$done = $this->install( $file );
			wp_delete_file( $file );
			if ( $done ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Installs a database file (plain, gzip, tar or tar.gz) in place of the current one.
	 *
	 * @param string $source File to install (left where it is).
	 */
	public function install( string $source ): bool {
		if ( ! $this->ensure_folder() ) {
			return false;
		}
		$incoming = $this->folder . '/incoming-' . wp_generate_password( 20, false, false ) . '.mmdb';
		$reader   = $this->unpack( $source, $incoming ) ? self::open( $incoming ) : null;
		if ( null === $reader ) {
			wp_delete_file( $incoming );
			return false;
		}
		$maxmind = 'maxmind' === self::vendor( $reader->metadata()['database_type'] );
		unset( $reader );
		$name = $maxmind ? self::MAXMIND_FILE : 'country-' . wp_generate_password( 20, false, false ) . '.mmdb';
		$old  = $this->dbip_path();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- moving a file inside the plugin's private folder.
		if ( ! rename( $incoming, $this->folder . '/' . $name ) || ! $this->config->set( self::SETTING, $maxmind ? '' : $name ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed install must leave a trace.
			error_log( '[bs-store] Geolocation: the database could not be moved into place.' );
			wp_delete_file( $incoming );
			return false;
		}
		if ( '' !== $old ) {
			wp_delete_file( $old );
		}
		if ( ! $maxmind ) {
			wp_delete_file( $this->maxmind_path() );
		}
		$this->reader = null;

		return true;
	}

	/**
	 * Full path of the DB-IP file named in the settings, '' when there is none.
	 */
	private function dbip_path(): string {
		$name = (string) $this->config->get( self::SETTING, '' );

		return 1 === preg_match( '/^country-[A-Za-z0-9]{20}\.mmdb$/', $name ) && is_file( $this->folder . '/' . $name ) ? $this->folder . '/' . $name : '';
	}

	/**
	 * Opens a file that must be a country or city database; null otherwise (logged).
	 *
	 * @param string $path File.
	 */
	private static function open( string $path ): ?MmdbReader {
		$reader = MmdbReader::open( $path );
		$type   = null === $reader ? '' : strtolower( $reader->metadata()['database_type'] );
		if ( null !== $reader && ( str_contains( $type, 'country' ) || str_contains( $type, 'city' ) ) ) {
			return $reader;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a refused file must leave a trace.
		error_log( '[bs-store] Geolocation: ' . basename( $path ) . ' is not a MaxMind DB country or city database (type "' . $type . '").' );

		return null;
	}

	/**
	 * Writes the database of the source to the target: gunzips, then takes the .mmdb out of a tar archive; false when
	 * it cannot be read, is too large or the archive holds no database (logged).
	 *
	 * @param string $source Source file.
	 * @param string $target Target file.
	 */
	private function unpack( string $source, string $target ): bool {
		$raw  = $target . '.raw';
		$done = $this->decompress( $source, $raw );
		if ( $done && TarReader::is_tar( $raw ) ) {
			$done = TarReader::extract( $raw, $target, self::MAX_BYTES );
		} elseif ( $done ) {
			$done = rename( $raw, $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- inside the plugin's private folder.
		}
		wp_delete_file( $raw );

		return $done;
	}

	/**
	 * Copies the source to the target, decompressing gzip; false when it cannot be read or is too large (logged).
	 *
	 * @param string $source Source file.
	 * @param string $target Target file.
	 */
	private function decompress( string $source, string $target ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- streamed copy of a large binary file; WP_Filesystem would load it whole.
		$magic = is_readable( $source ) ? (string) file_get_contents( $source, false, null, 0, 2 ) : '';
		$in    = "\x1F\x8B" === $magic ? gzopen( $source, 'rb' ) : fopen( $source, 'rb' );
		$out   = fopen( $target, 'wb' );
		$bytes = 0;
		$ok    = false !== $in && false !== $out;
		$steps = intdiv( self::MAX_BYTES, self::CHUNK );
		for ( $i = 0; $ok && $i <= $steps; $i++ ) {
			$chunk = "\x1F\x8B" === $magic ? gzread( $in, self::CHUNK ) : fread( $in, self::CHUNK );
			if ( false === $chunk || '' === $chunk ) {
				break;
			}
			$bytes += strlen( $chunk );
			$ok     = $bytes <= self::MAX_BYTES && false !== fwrite( $out, $chunk );
		}
		if ( false !== $in ) {
			"\x1F\x8B" === $magic ? gzclose( $in ) : fclose( $in );
		}
		if ( false !== $out ) {
			fclose( $out );
		}
		// phpcs:enable
		if ( ! $ok || 0 === $bytes ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed install must leave a trace.
			error_log( '[bs-store] Geolocation: the database file could not be copied (' . $bytes . ' bytes read).' );
			return false;
		}

		return true;
	}

	/**
	 * Creates the folder with a deny-all .htaccess and empty index.php files (also so an FTP upload has its place).
	 */
	public function ensure_folder(): bool {
		if ( ! wp_mkdir_p( $this->folder ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed install must leave a trace.
			error_log( '[bs-store] Geolocation: the folder ' . $this->folder . ' cannot be created.' );
			return false;
		}
		foreach ( array(
			dirname( $this->folder ) . '/.htaccess' => "Require all denied\nDeny from all\n",
			dirname( $this->folder ) . '/index.php' => "<?php\n// Silence is golden.\n",
			$this->folder . '/index.php'            => "<?php\n// Silence is golden.\n",
		) as $path => $content ) {
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small guard files in a folder the plugin owns.
			}
		}

		return true;
	}
}
