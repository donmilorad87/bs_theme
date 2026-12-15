<?php
/**
 * "Preview the shop as this IP": the signed cookie that lets a logged-in administrator see the storefront as a visitor
 * from another address would.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * Value: "<ip>|<user id>|<expires>|<HMAC-SHA256>". It is read only for the user it was made for and only while that
 * user is an administrator (GeolocationController checks the capability), so a copied cookie does nothing for a
 * visitor. It is never a request header and never changes what other visitors see.
 */
final class PreviewCookie {

	public const NAME = 'bs_store_geo_preview';

	/** One hour. */
	public const LIFETIME = 3600;

	/**
	 * Signed value; '' when the address is not valid.
	 *
	 * @param string $ip      Address to preview as.
	 * @param int    $user_id Administrator.
	 * @param int    $expires Unix time.
	 * @param string $secret  Signing key.
	 */
	public static function value( string $ip, int $user_id, int $expires, string $secret ): string {
		if ( null === IpAddress::binary( $ip ) ) {
			return '';
		}
		$data = $ip . '|' . $user_id . '|' . $expires;

		return $data . '|' . hash_hmac( 'sha256', $data, $secret );
	}

	/**
	 * Address of a valid, unexpired cookie of this user; null otherwise.
	 *
	 * @param string $value   Cookie value.
	 * @param int    $user_id Current user (0 = logged out).
	 * @param int    $now     Unix time.
	 * @param string $secret  Signing key.
	 */
	public static function read( string $value, int $user_id, int $now, string $secret ): ?string {
		$parts = explode( '|', $value );
		if ( 4 !== count( $parts ) || $user_id <= 0 || (string) $user_id !== $parts[1] || (int) $parts[2] <= $now ) {
			return null;
		}
		$data = $parts[0] . '|' . $parts[1] . '|' . $parts[2];

		return hash_equals( hash_hmac( 'sha256', $data, $secret ), $parts[3] ) && null !== IpAddress::binary( $parts[0] ) ? $parts[0] : null;
	}
}
