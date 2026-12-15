<?php
/**
 * Writes tiny MaxMind DB (MMDB) files for the tests, following the public format specification
 * (https://maxmind.github.io/MaxMind-DB/): binary search tree, 16 zero bytes, data section, metadata marker, metadata map.
 *
 * Only what the reader needs is written: an IPv6 tree (IPv4 networks live under ::/96), records of 24, 28 or 32 bits,
 * per-country data maps shaped like DB-IP / GeoLite2 Country ({continent: {...}, country: {iso_code: "XX"}}), with the
 * "iso_code" key stored once and reached through a pointer, so pointer decoding and value skipping are both exercised.
 * Networks must not overlap.
 *
 * Also usable from the command line to make a database for a manual check:
 *   php tests/php/fixtures/MmdbWriter.php out.mmdb 8.8.8.0/24=US 2001:db8::/32=DE
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests\Fixtures;

/**
 * MMDB file builder for tests.
 */
final class MmdbWriter {

	/**
	 * Builds the file contents.
	 *
	 * @param array<string,string> $networks    CIDR => ISO country code.
	 * @param int                  $record_size 24, 28 or 32.
	 * @param string               $type        database_type metadata value.
	 */
	public static function build( array $networks, int $record_size = 24, string $type = 'DBIP-Country-Lite' ): string {
		$data    = self::str( 'iso_code' );
		$offsets = array();
		foreach ( array_unique( array_values( $networks ) ) as $iso ) {
			$offsets[ $iso ] = strlen( $data );
			$continent       = self::map(
				array(
					self::str( 'code' )       => self::str( 'EU' ),
					self::str( 'geoname_id' ) => self::uint( 6, 6255148 ),
					self::str( 'names' )      => self::map( array( self::str( 'en' ) => self::str( 'Europe' ) ) ),
				)
			);
			// GeoLite2 City records carry city and location maps (with doubles, type 3) before "country".
			$city  = str_contains( $type, 'City' ) ? array(
				self::str( 'city' )     => self::map( array( self::str( 'names' ) => self::map( array( self::str( 'en' ) => self::str( 'Testville' ) ) ) ) ),
				self::str( 'location' ) => self::map( array( self::str( 'latitude' ) => chr( ( 3 << 5 ) | 8 ) . pack( 'E', 44.8125 ) ) ),
			) : array();
			$data .= self::map(
				$city + array(
					self::str( 'continent' ) => $continent,
					// Array (extended type 11) of a string and boolean true (extended type 14, value in the size bits).
					self::str( 'flags' )     => chr( 2 ) . chr( 11 - 7 ) . self::str( 'a' ) . chr( 1 ) . chr( 14 - 7 ),
					// Key "iso_code" as a pointer to data offset 0.
					self::str( 'country' )   => self::map( array( chr( 1 << 5 ) . chr( 0 ) => self::str( $iso ) ) ),
				)
			);
		}

		$nodes = array( array( null, null ) );
		foreach ( $networks as $cidr => $iso ) {
			self::insert( $nodes, self::bits( $cidr ), $offsets[ $iso ] );
		}
		$count = count( $nodes );
		$tree  = '';
		foreach ( $nodes as $node ) {
			$tree .= self::node( self::record( $node[0], $count ), self::record( $node[1], $count ), $record_size );
		}

		$meta = self::map(
			array(
				self::str( 'binary_format_major_version' ) => self::uint( 5, 2 ),
				self::str( 'binary_format_minor_version' ) => self::uint( 5, 0 ),
				self::str( 'build_epoch' )                 => self::uint( 9, 1764547200 ),
				self::str( 'database_type' )               => self::str( $type ),
				self::str( 'description' )                 => self::map( array( self::str( 'en' ) => self::str( 'Test database' ) ) ),
				self::str( 'ip_version' )                  => self::uint( 5, 6 ),
				self::str( 'node_count' )                  => self::uint( 6, $count ),
				self::str( 'record_size' )                 => self::uint( 5, $record_size ),
			)
		);

		return $tree . str_repeat( "\0", 16 ) . $data . "\xAB\xCD\xEFMaxMind.com" . $meta;
	}

	/**
	 * Bits of a network in the IPv6 tree.
	 *
	 * @param string $cidr Network.
	 * @return int[]
	 */
	private static function bits( string $cidr ): array {
		[ $address, $length ] = explode( '/', $cidr );
		$binary               = (string) inet_pton( $address );
		$length               = (int) $length;
		if ( 4 === strlen( $binary ) ) {
			$binary  = str_repeat( "\0", 12 ) . $binary;
			$length += 96;
		}
		$bits = array();
		for ( $i = 0; $i < $length; $i++ ) {
			$bits[] = ( ord( $binary[ intdiv( $i, 8 ) ] ) >> ( 7 - $i % 8 ) ) & 1;
		}

		return $bits;
	}

	/**
	 * Adds one network to the tree.
	 *
	 * @param array<int,array{0:int|string|null,1:int|string|null}> $nodes  Tree.
	 * @param int[]                                                 $bits   Network bits.
	 * @param int                                                   $offset Data offset.
	 */
	private static function insert( array &$nodes, array $bits, int $offset ): void {
		$current = 0;
		$last    = count( $bits ) - 1;
		foreach ( $bits as $i => $bit ) {
			if ( $i === $last ) {
				$nodes[ $current ][ $bit ] = 'data:' . $offset;
				return;
			}
			if ( null === $nodes[ $current ][ $bit ] ) {
				$nodes[]                   = array( null, null );
				$nodes[ $current ][ $bit ] = count( $nodes ) - 1;
			}
			$current = (int) $nodes[ $current ][ $bit ];
		}
	}

	/**
	 * Record value of a tree slot.
	 *
	 * @param int|string|null $slot  Node index, 'data:<offset>' or null (no data).
	 * @param int             $count Node count.
	 */
	private static function record( $slot, int $count ): int {
		if ( null === $slot ) {
			return $count;
		}
		if ( is_string( $slot ) ) {
			return $count + 16 + (int) substr( $slot, 5 );
		}

		return $slot;
	}

	/**
	 * One tree node.
	 *
	 * @param int $left  Left record.
	 * @param int $right Right record.
	 * @param int $size  Record size in bits.
	 */
	private static function node( int $left, int $right, int $size ): string {
		if ( 24 === $size ) {
			return substr( pack( 'N', $left ), 1 ) . substr( pack( 'N', $right ), 1 );
		}
		if ( 28 === $size ) {
			return substr( pack( 'N', $left ), 1 ) . chr( ( ( $left >> 24 ) & 0x0F ) << 4 | ( ( $right >> 24 ) & 0x0F ) ) . substr( pack( 'N', $right ), 1 );
		}

		return pack( 'N', $left ) . pack( 'N', $right );
	}

	/**
	 * UTF-8 string field.
	 *
	 * @param string $text Text (shorter than 285 bytes).
	 */
	private static function str( string $text ): string {
		$length = strlen( $text );

		return $length < 29 ? chr( ( 2 << 5 ) | $length ) . $text : chr( ( 2 << 5 ) | 29 ) . chr( $length - 29 ) . $text;
	}

	/**
	 * Unsigned integer field (type 5 uint16, 6 uint32, 9 uint64).
	 *
	 * @param int $type  Type.
	 * @param int $value Value.
	 */
	private static function uint( int $type, int $value ): string {
		$bytes = ltrim( pack( 'J', $value ), "\0" );
		$size  = strlen( $bytes );

		return $type < 8 ? chr( ( $type << 5 ) | $size ) . $bytes : chr( $size ) . chr( $type - 7 ) . $bytes;
	}

	/**
	 * Map field.
	 *
	 * @param array<string,string> $pairs Encoded key => encoded value.
	 */
	private static function map( array $pairs ): string {
		$body = '';
		foreach ( $pairs as $key => $value ) {
			$body .= $key . $value;
		}

		return chr( ( 7 << 5 ) | count( $pairs ) ) . $body;
	}
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- command-line helper for tests.
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	$bs_store_networks = array();
	foreach ( array_slice( $argv, 2 ) as $bs_store_pair ) {
		[ $bs_store_cidr, $bs_store_iso ]    = explode( '=', $bs_store_pair );
		$bs_store_networks[ $bs_store_cidr ] = $bs_store_iso;
	}
	file_put_contents( $argv[1], MmdbWriter::build( $bs_store_networks ) );
	echo 'Wrote ' . $argv[1] . "\n";
}
