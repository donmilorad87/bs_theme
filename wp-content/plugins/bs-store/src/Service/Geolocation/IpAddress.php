<?php
/**
 * IP address helpers for geolocation: parsing (IPv4 and IPv6), local addresses, and the whitelist entries.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * Whitelist entries (Preferences → Geolocation):
 * - IPv4 prefix of whole numbers, as in thirty bees: "66.249.64" covers 66.249.64.0–255, "127" covers 127.x.x.x.
 *   A full address matches only itself (thirty bees compared text, so "64.68.90.1" also let in 64.68.90.100–199).
 * - CIDR for IPv4 or IPv6: "10.0.0.0/8", "2001:db8::/32".
 * - A full IPv6 address.
 */
final class IpAddress {

	/** Separators accepted in a pasted list: lines, commas, and thirty bees' semicolons. */
	private const LIST_SEPARATORS = "/[\r\n,;]+/";

	/**
	 * Packed address (4 or 16 bytes), null when the text is not one IP address.
	 *
	 * @param string $ip Address.
	 */
	public static function binary( string $ip ): ?string {
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$packed = inet_pton( $ip );

		return false === $packed ? null : $packed;
	}

	/**
	 * What kind of address it is: public (a database can place it), loopback (this machine), private (a home, office
	 * or container network), reserved (link-local and other special ranges), invalid.
	 *
	 * @param string $ip Address.
	 */
	public static function kind( string $ip ): string {
		if ( null === self::binary( $ip ) ) {
			return 'invalid';
		}
		if ( self::matches( $ip, '127.0.0.0/8' ) || self::matches( $ip, '::1' ) ) {
			return 'loopback';
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE ) ) {
			return 'private';
		}

		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE ) ? 'reserved' : 'public';
	}

	/**
	 * Whether a whitelist entry is valid.
	 *
	 * @param string $entry Entry.
	 */
	public static function valid_entry( string $entry ): bool {
		return null !== self::v4_prefix( $entry ) || null !== self::cidr( $entry ) || ( str_contains( $entry, ':' ) && null !== self::binary( $entry ) );
	}

	/**
	 * Whether an address is covered by a whitelist entry.
	 *
	 * @param string $ip    Visitor address.
	 * @param string $entry Valid entry.
	 */
	public static function matches( string $ip, string $entry ): bool {
		$packed = self::binary( $ip );
		if ( null === $packed ) {
			return false;
		}
		$prefix = self::v4_prefix( $entry );
		if ( null !== $prefix ) {
			return 4 === strlen( $packed ) && str_starts_with( $packed, $prefix );
		}
		$cidr = self::cidr( $entry );
		if ( null !== $cidr ) {
			return strlen( $packed ) === strlen( $cidr[0] ) && self::same_bits( $packed, $cidr[0], $cidr[1] );
		}

		return self::binary( $entry ) === $packed;
	}

	/**
	 * Splits a typed or pasted list into valid and invalid entries.
	 *
	 * @param string $text One entry per line (commas and semicolons also separate).
	 * @return array{valid:string[],invalid:string[]}
	 */
	public static function parse_list( string $text ): array {
		$list = array(
			'valid'   => array(),
			'invalid' => array(),
		);
		foreach ( (array) preg_split( self::LIST_SEPARATORS, $text ) as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' !== $entry ) {
				$list[ self::valid_entry( $entry ) ? 'valid' : 'invalid' ][] = $entry;
			}
		}

		return $list;
	}

	/**
	 * Packed bytes of an IPv4 prefix of 1 to 4 whole numbers, null when the entry is not one.
	 *
	 * @param string $entry Entry.
	 */
	private static function v4_prefix( string $entry ): ?string {
		if ( 1 !== preg_match( '/^\d{1,3}(\.\d{1,3}){0,3}$/', $entry ) ) {
			return null;
		}
		$bytes = '';
		foreach ( explode( '.', $entry ) as $part ) {
			if ( (int) $part > 255 ) {
				return null;
			}
			$bytes .= chr( (int) $part );
		}

		return $bytes;
	}

	/**
	 * Network address and prefix length of a CIDR entry, null when the entry is not one.
	 *
	 * @param string $entry Entry.
	 * @return array{0:string,1:int}|null
	 */
	private static function cidr( string $entry ): ?array {
		if ( 1 !== preg_match( '#^([0-9A-Fa-f:.]+)/(\d{1,3})$#', $entry, $parts ) ) {
			return null;
		}
		$packed = self::binary( $parts[1] );
		$length = (int) $parts[2];

		return null === $packed || $length > strlen( $packed ) * 8 ? null : array( $packed, $length );
	}

	/**
	 * Whether two packed addresses of the same length share their first bits.
	 *
	 * @param string $a    Address.
	 * @param string $b    Address.
	 * @param int    $bits Bits to compare.
	 */
	private static function same_bits( string $a, string $b, int $bits ): bool {
		$whole = intdiv( $bits, 8 );
		if ( substr( $a, 0, $whole ) !== substr( $b, 0, $whole ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

		return ( ord( $a[ $whole ] ) & $mask ) === ( ord( $b[ $whole ] ) & $mask );
	}
}
