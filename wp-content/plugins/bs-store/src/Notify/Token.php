<?php
/**
 * Signed, optionally expiring tokens for links that work without login (unsubscribe, cart recovery).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Pure function, no WordPress: "<base64url payload>.<base64url HMAC-SHA256>". The key comes from the caller
 * (wp_salt() on a site), so the tests need no WordPress.
 */
final class Token {

	/**
	 * Signs parts and an expiry.
	 *
	 * @param string[] $parts   Values the link carries (ids, a channel, an email).
	 * @param int      $expires Unix time after which it is refused, 0 for never.
	 * @param string   $key     Secret key.
	 */
	public static function sign( array $parts, int $expires, string $key ): string {
		$payload = self::b64( (string) wp_json_encode( array( $expires, array_values( array_map( 'strval', $parts ) ) ) ) );

		return $payload . '.' . self::b64( hash_hmac( 'sha256', $payload, $key, true ) );
	}

	/**
	 * Checks a token.
	 *
	 * @param string $token Token from the link.
	 * @param int    $now   Current Unix time.
	 * @param string $key   Secret key.
	 * @return string[]|null The parts, null when the token is forged, damaged or expired.
	 */
	public static function verify( string $token, int $now, string $key ): ?array {
		$pieces = explode( '.', $token );
		if ( 2 !== count( $pieces ) || '' === $key ) {
			return null;
		}
		if ( ! hash_equals( self::b64( hash_hmac( 'sha256', $pieces[0], $key, true ) ), $pieces[1] ) ) {
			return null;
		}
		$data = json_decode( (string) base64_decode( strtr( $pieces[0], '-_', '+/' ), true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- base64url payload of our own signed token.
		if ( ! is_array( $data ) || 2 !== count( $data ) || ! is_int( $data[0] ) || ! is_array( $data[1] ) ) {
			return null;
		}
		if ( 0 !== $data[0] && $now > $data[0] ) {
			return null;
		}

		return array_map( 'strval', $data[1] );
	}

	/**
	 * Base64url without padding (RFC 4648 §5).
	 *
	 * @param string $bytes Bytes.
	 */
	public static function b64( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- base64url encoding of binary data.
	}

	/**
	 * Decodes base64url (with or without padding); '' when invalid.
	 *
	 * @param string $text Text.
	 */
	public static function unb64( string $text ): string {
		$decoded = base64_decode( strtr( $text, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- base64url decoding of keys and payloads.

		return false === $decoded ? '' : $decoded;
	}
}
