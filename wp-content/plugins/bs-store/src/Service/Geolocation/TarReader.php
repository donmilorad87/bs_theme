<?php
/**
 * Reads the database out of a .tar archive, as MaxMind ships it (GeoLite2-City_YYYYMMDD/GeoLite2-City.mmdb next to
 * COPYRIGHT.txt and LICENSE.txt), in plain PHP: no phar extension, which shared hosts often lack or lock down.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * Tar format (POSIX ustar, also what GNU tar writes for short names): 512-byte headers, the size as octal text, the
 * content padded to a multiple of 512, two zero blocks at the end. Only the content of the first regular file whose
 * name ends in ".mmdb" is used; the name inside the archive never becomes a path, so "../" names cannot write anywhere.
 */
final class TarReader {

	private const BLOCK = 512;

	/** Most entries looked at (a MaxMind archive has four). */
	private const MAX_ENTRIES = 1000;

	/** Bytes copied per step. */
	private const CHUNK = 1048576;

	/**
	 * Whether a 512-byte block is a tar header (its checksum matches; every tar writer sets it).
	 *
	 * @param string $block First bytes of a file or of an entry.
	 */
	public static function is_header( string $block ): bool {
		if ( self::BLOCK !== strlen( $block ) || str_repeat( "\0", self::BLOCK ) === $block ) {
			return false;
		}
		$stored = self::octal( substr( $block, 148, 8 ) );
		$sum    = array_sum( array_map( 'ord', str_split( substr_replace( $block, '        ', 148, 8 ) ) ) );

		return null !== $stored && $stored === $sum;
	}

	/**
	 * Whether a file is a tar archive.
	 *
	 * @param string $path File.
	 */
	public static function is_tar( string $path ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- first block of a local file.
		return is_readable( $path ) && self::is_header( (string) file_get_contents( $path, false, null, 0, self::BLOCK ) );
	}

	/**
	 * Copies the first ".mmdb" file of the archive to the target; false when there is none, the archive is broken or
	 * truncated, or the file is larger than allowed (logged).
	 *
	 * @param string $archive   Tar file.
	 * @param string $target    File to write.
	 * @param int    $max_bytes Largest file accepted.
	 */
	public static function extract( string $archive, string $target, int $max_bytes ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- streamed reading of a large local archive.
		$in = is_readable( $archive ) ? fopen( $archive, 'rb' ) : false;
		if ( false === $in ) {
			return self::fail( 'the archive cannot be opened' );
		}
		$result = 'no .mmdb file in the archive';
		for ( $i = 0; $i < self::MAX_ENTRIES; $i++ ) {
			$block = (string) fread( $in, self::BLOCK );
			if ( self::BLOCK !== strlen( $block ) || ! self::is_header( $block ) ) {
				$result = self::BLOCK === strlen( $block ) && str_repeat( "\0", self::BLOCK ) === $block ? $result : 'the archive is broken or cut short';
				break;
			}
			$size = self::octal( substr( $block, 124, 12 ) );
			if ( null === $size ) {
				$result = 'an entry has no readable size';
				break;
			}
			if ( in_array( $block[156], array( '0', "\0" ), true ) && str_ends_with( strtolower( self::name( $block ) ), '.mmdb' ) ) {
				$result = $size > $max_bytes ? 'the database is larger than allowed' : self::copy( $in, $target, $size );
				break;
			}
			fseek( $in, (int) ( ceil( $size / self::BLOCK ) * self::BLOCK ), SEEK_CUR );
		}
		fclose( $in );
		// phpcs:enable

		return '' === $result ? true : self::fail( $result );
	}

	/**
	 * Copies a number of bytes from the archive to the target; '' when done, else what went wrong.
	 *
	 * @param resource $in     Archive, at the start of the content.
	 * @param string   $target File to write.
	 * @param int      $size   Bytes.
	 */
	private static function copy( $in, string $target, int $size ): string {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- see extract().
		$out = fopen( $target, 'wb' );
		if ( false === $out ) {
			return 'the target file cannot be written';
		}
		$left  = $size;
		$steps = intdiv( $size, self::CHUNK ) + 1;
		for ( $i = 0; $i < $steps && $left > 0; $i++ ) {
			$chunk = (string) fread( $in, min( self::CHUNK, $left ) );
			if ( '' === $chunk || false === fwrite( $out, $chunk ) ) {
				break;
			}
			$left -= strlen( $chunk );
		}
		fclose( $out );
		// phpcs:enable

		return 0 === $left ? '' : 'the archive is cut short';
	}

	/**
	 * Entry name: ustar prefix + name.
	 *
	 * @param string $block Header.
	 */
	private static function name( string $block ): string {
		$name   = rtrim( substr( $block, 0, 100 ), "\0" );
		$prefix = 'ustar' === substr( $block, 257, 5 ) ? rtrim( substr( $block, 345, 155 ), "\0" ) : '';

		return '' === $prefix ? $name : $prefix . '/' . $name;
	}

	/**
	 * Number of an octal header field, null when it is not one (base-256 sizes are for files over 8 GB: refused).
	 *
	 * @param string $field Field bytes.
	 */
	private static function octal( string $field ): ?int {
		$text = trim( $field, "\0 " );

		return 1 === preg_match( '/^[0-7]{1,11}$/', $text ) ? (int) octdec( $text ) : null;
	}

	/**
	 * Logs why the archive was refused.
	 *
	 * @param string $why Reason.
	 */
	private static function fail( string $why ): bool {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a refused archive must leave a trace.
		error_log( '[bs-store] Geolocation: ' . $why . '.' );

		return false;
	}
}
