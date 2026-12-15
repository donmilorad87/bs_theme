<?php
/**
 * Reads the country of an IP address from a MaxMind DB file (DB-IP "IP to Country Lite" or MaxMind GeoLite2 Country),
 * in plain PHP, following the public format specification: https://maxmind.github.io/MaxMind-DB/
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * Why a file reader and not a MySQL table: the country database is ~7 MB as one file and the reader only seeks to the
 * ~130 tree nodes and the one data record of a lookup, so it needs no PHP extension, no import step (a CSV import of
 * ~25 MB / ~700 000 ranges would need chunked requests on shared hosting) and almost no memory.
 *
 * Only the country ISO code and a few metadata keys are decoded. Every loop has a fixed upper bound; values that are not
 * wanted are skipped with a counter instead of recursion.
 */
final class MmdbReader {

	private const MARKER = "\xAB\xCD\xEFMaxMind.com";

	/** The metadata is in the last 128 KiB of the file. */
	private const METADATA_WINDOW = 131072;

	/** Data section field types. */
	private const POINTER    = 1;
	private const UTF8       = 2;
	private const DOUBLE     = 3;
	private const UINT16     = 5;
	private const UINT32     = 6;
	private const MAP        = 7;
	private const UINT64     = 9;
	private const UINT128    = 10;
	private const ARRAY_TYPE = 11;
	private const BOOLEAN    = 14;
	private const FLOAT      = 15;

	/** Most fields skipped while looking for one key (a country record has a few dozen). */
	private const MAX_SKIP = 10000;

	/** Most entries read in one map. */
	private const MAX_MAP = 1000;

	/**
	 * Open file.
	 *
	 * @var resource
	 */
	private $handle;

	/** Bytes of the search tree. */
	private int $tree_size;

	/** Node where IPv4 addresses start in an IPv6 tree (after 96 zero bits). */
	private ?int $ipv4_start = null;

	/**
	 * Constructor.
	 *
	 * @param resource            $handle Open file.
	 * @param array<string,mixed> $meta   Metadata.
	 */
	private function __construct( $handle, private readonly array $meta ) {
		$this->handle    = $handle;
		$this->tree_size = intdiv( $meta['record_size'] * 2, 8 ) * $meta['node_count'];
	}

	/**
	 * Opens a database; null when the file is missing or is not a usable MaxMind DB (logged).
	 *
	 * @param string $path File.
	 */
	public static function open( string $path ): ?self {
		$size   = is_readable( $path ) ? (int) filesize( $path ) : 0;
		$handle = $size > 0 ? fopen( $path, 'rb' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- read-only random access to a large file.
		if ( false === $handle ) {
			return null;
		}
		$window = min( $size, self::METADATA_WINDOW );
		fseek( $handle, $size - $window );
		$tail  = (string) fread( $handle, $window ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see fopen.
		$found = strrpos( $tail, self::MARKER );
		$meta  = false === $found ? null : self::read_metadata( $handle, $size - $window + $found + strlen( self::MARKER ) );
		if ( null === $meta || intdiv( $meta['record_size'] * 2, 8 ) * $meta['node_count'] + 16 > $size ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- see fopen.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a broken database must leave a trace.
			error_log( '[bs-store] Geolocation: ' . $path . ' is not a usable MaxMind DB file.' );
			return null;
		}

		return new self( $handle, $meta );
	}

	/**
	 * Metadata: database_type, build_epoch, ip_version, record_size, node_count, description (English).
	 *
	 * @return array{database_type:string,build_epoch:int,ip_version:int,record_size:int,node_count:int,description:string}
	 */
	public function metadata(): array {
		return $this->meta;
	}

	/**
	 * ISO country code of an address (upper case), null when the database has none or the text is not an address.
	 *
	 * @param string $ip IPv4 or IPv6 address.
	 */
	public function country( string $ip ): ?string {
		$packed = IpAddress::binary( $ip );
		if ( null === $packed || ( 4 === $this->meta['ip_version'] && 16 === strlen( $packed ) ) ) {
			return null;
		}
		$node = 4 === strlen( $packed ) && 6 === $this->meta['ip_version'] ? $this->ipv4_start() : 0;
		$bits = strlen( $packed ) * 8;
		$last = $this->meta['node_count'];
		for ( $i = 0; $i < $bits && $node < $last; $i++ ) {
			$node = $this->record( $node, ( ord( $packed[ intdiv( $i, 8 ) ] ) >> ( 7 - $i % 8 ) ) & 1 );
		}
		if ( $node <= $last ) {
			return null;
		}
		$base  = $this->tree_size + 16;
		$value = $this->find( $base + $node - $last - 16, $base, array( 'country', 'iso_code' ) );

		return is_string( $value ) && 1 === preg_match( '/^[A-Za-z]{2}$/', $value ) ? strtoupper( $value ) : null;
	}

	/**
	 * Reads the metadata map.
	 *
	 * @param resource $handle Open file.
	 * @param int      $start  Offset of the map.
	 * @return array<string,mixed>|null
	 */
	private static function read_metadata( $handle, int $start ): ?array {
		$probe = new self(
			$handle,
			array(
				'record_size' => 0,
				'node_count'  => 0,
			)
		);
		$meta  = array();
		foreach ( array( 'database_type', 'build_epoch', 'ip_version', 'record_size', 'node_count' ) as $key ) {
			$meta[ $key ] = $probe->find( $start, $start, array( $key ) );
		}
		$meta['description']   = (string) ( $probe->find( $start, $start, array( 'description', 'en' ) ) ?? '' );
		$meta['database_type'] = (string) ( $meta['database_type'] ?? '' );
		$meta['build_epoch']   = (int) ( $meta['build_epoch'] ?? 0 );
		$valid                 = in_array( $meta['record_size'], array( 24, 28, 32 ), true ) && in_array( $meta['ip_version'], array( 4, 6 ), true ) && is_int( $meta['node_count'] ) && $meta['node_count'] > 0;

		return $valid ? $meta : null;
	}

	/**
	 * Node of the first IPv4 bit in an IPv6 tree.
	 */
	private function ipv4_start(): int {
		if ( null === $this->ipv4_start ) {
			$node = 0;
			for ( $i = 0; $i < 96 && $node < $this->meta['node_count']; $i++ ) {
				$node = $this->record( $node, 0 );
			}
			$this->ipv4_start = $node;
		}

		return $this->ipv4_start;
	}

	/**
	 * Left (0) or right (1) record of a tree node.
	 *
	 * @param int $node Node.
	 * @param int $bit  0 or 1.
	 */
	private function record( int $node, int $bit ): int {
		$size  = $this->meta['record_size'];
		$bytes = $this->read( $node * intdiv( $size * 2, 8 ), intdiv( $size * 2, 8 ) );
		if ( 24 === $size ) {
			return self::uint( substr( $bytes, $bit * 3, 3 ) );
		}
		if ( 32 === $size ) {
			return self::uint( substr( $bytes, $bit * 4, 4 ) );
		}
		$middle = ord( $bytes[3] );

		return 0 === $bit
			? ( ( $middle & 0xF0 ) << 20 ) | self::uint( substr( $bytes, 0, 3 ) )
			: ( ( $middle & 0x0F ) << 24 ) | self::uint( substr( $bytes, 4, 3 ) );
	}

	/**
	 * Scalar value at a key path inside nested maps, null when a key is missing.
	 *
	 * @param int      $offset Offset of the outer map.
	 * @param int      $base   Start of the data section (pointers are relative to it).
	 * @param string[] $path   Keys.
	 * @return string|int|bool|null
	 */
	private function find( int $offset, int $base, array $path ) {
		foreach ( $path as $want ) {
			[ $type, $size, $offset ] = $this->field( $this->follow( $offset, $base ), $base );
			if ( self::MAP !== $type ) {
				return null;
			}
			$found   = false;
			$entries = min( $size, self::MAX_MAP );
			for ( $i = 0; $i < $entries && ! $found; $i++ ) {
				$key    = $this->scalar( $offset, $base );
				$offset = $this->skip( $offset, $base, 1 );
				$found  = $key === $want;
				if ( ! $found ) {
					$offset = $this->skip( $offset, $base, 1 );
				}
			}
			if ( ! $found ) {
				return null;
			}
		}

		return $this->scalar( $offset, $base );
	}

	/**
	 * String, unsigned integer or boolean at an offset (through a pointer); null for other types.
	 *
	 * @param int $offset Offset.
	 * @param int $base   Data section start.
	 * @return string|int|bool|null
	 */
	private function scalar( int $offset, int $base ) {
		[ $type, $size, $start ] = $this->field( $this->follow( $offset, $base ), $base );

		return match ( $type ) {
			self::UTF8                                => $this->read( $start, $size ),
			self::UINT16, self::UINT32, self::UINT64  => $size > 0 && $size <= 8 ? self::uint( $this->read( $start, $size ) ) : 0,
			self::BOOLEAN                             => 1 === $size,
			default                                   => null,
		};
	}

	/**
	 * Offset after a number of fields (a pointer counts as one field and is not followed).
	 *
	 * @param int $offset Offset.
	 * @param int $base   Data section start.
	 * @param int $count  Fields to skip.
	 */
	private function skip( int $offset, int $base, int $count ): int {
		for ( $steps = 0; $count > 0 && $steps < self::MAX_SKIP; $steps++ ) {
			[ $type, $size, $next ] = $this->field( $offset, $base );
			--$count;
			$offset = match ( $type ) {
				self::POINTER, self::MAP, self::ARRAY_TYPE, self::BOOLEAN => $next,
				default => $next + $size,
			};
			if ( self::MAP === $type ) {
				$count += 2 * $size;
			} elseif ( self::ARRAY_TYPE === $type ) {
				$count += $size;
			}
		}

		return $offset;
	}

	/**
	 * Offset a pointer points to, or the same offset when the field is not a pointer.
	 *
	 * @param int $offset Offset.
	 * @param int $base   Data section start.
	 */
	private function follow( int $offset, int $base ): int {
		[ $type, $target ] = $this->field( $offset, $base, true );

		return self::POINTER === $type ? $target : $offset;
	}

	/**
	 * Decodes a field header.
	 *
	 * @param int  $offset  Offset of the control byte.
	 * @param int  $base    Data section start.
	 * @param bool $resolve For a pointer: return its target instead of its size.
	 * @return array{0:int,1:int,2:int} type, size (or pointer target), offset after the header (after a pointer: after its bytes).
	 */
	private function field( int $offset, int $base, bool $resolve = false ): array {
		$head    = $this->read( $offset, 5 ) . "\0\0\0\0\0";
		$control = ord( $head[0] );
		$type    = $control >> 5;
		if ( self::POINTER === $type ) {
			$length = ( ( $control >> 3 ) & 3 ) + 1;
			$value  = self::uint( substr( $head, 1, $length ) );
			$target = match ( $length ) {
				1 => ( ( $control & 7 ) << 8 ) | $value,
				2 => ( ( ( $control & 7 ) << 16 ) | $value ) + 2048,
				3 => ( ( ( $control & 7 ) << 24 ) | $value ) + 526336,
				default => $value,
			};

			return array( self::POINTER, $resolve ? $base + $target : 0, $offset + 1 + $length );
		}
		$used = 1;
		if ( 0 === $type ) {
			$type = 7 + ord( $head[1] );
			$used = 2;
		}
		$size = $control & 0x1F;
		if ( $size >= 29 ) {
			$extra = $size - 28;
			$size  = array(
				1 => 29,
				2 => 285,
				3 => 65821,
			)[ $extra ] + self::uint( substr( $head, $used, $extra ) );
			$used += $extra;
		}
		if ( self::DOUBLE === $type || self::UINT128 === $type || self::FLOAT === $type ) {
			$size = min( $size, 16 );
		}

		return array( $type, $size, $offset + $used );
	}

	/**
	 * Big-endian unsigned integer.
	 *
	 * @param string $bytes Up to 8 bytes.
	 */
	private static function uint( string $bytes ): int {
		$value  = 0;
		$length = min( strlen( $bytes ), 8 );
		for ( $i = 0; $i < $length; $i++ ) {
			$value = ( $value << 8 ) | ord( $bytes[ $i ] );
		}

		return $value;
	}

	/**
	 * Bytes of the file.
	 *
	 * @param int $offset Offset.
	 * @param int $length Bytes.
	 */
	private function read( int $offset, int $length ): string {
		if ( $length <= 0 || 0 !== fseek( $this->handle, $offset ) ) {
			return '';
		}

		return (string) fread( $this->handle, $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- see open().
	}
}
