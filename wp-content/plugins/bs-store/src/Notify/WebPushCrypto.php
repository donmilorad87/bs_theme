<?php
/**
 * Web Push with PHP's openssl only: VAPID keys (P-256), the VAPID JWT (RFC 8292, ES256) and payload encryption
 * (RFC 8291 + RFC 8188 "aes128gcm", one record).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Pure functions, no WordPress. Tested against the RFC 8291 Appendix A vectors (WebPushCryptoTest).
 */
final class WebPushCrypto {

	/** DER prefix of a P-256 SubjectPublicKeyInfo before the 65-byte uncompressed point. */
	private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	/** Record size written in the header (RFC 8188); one record carries the whole payload. */
	public const RECORD_SIZE = 4096;

	/** Largest payload a push service must accept (4096 minus header, padding delimiter and tag). */
	public const MAX_PAYLOAD = 3993;

	/** VAPID JWT lifetime (RFC 8292 allows at most 24 hours). */
	private const JWT_LIFETIME = 43200;

	/**
	 * New P-256 key pair for VAPID.
	 *
	 * @return array{private:string,public:string} PEM private key, raw 65-byte public key; both '' when openssl fails.
	 */
	public static function generate_keys(): array {
		$key = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name'       => 'prime256v1',
			)
		);
		$pem = '';
		if ( false === $key || ! openssl_pkey_export( $key, $pem ) ) {
			return array(
				'private' => '',
				'public'  => '',
			);
		}
		$details = openssl_pkey_get_details( $key );

		return array(
			'private' => $pem,
			'public'  => "\x04" . self::pad32( (string) ( $details['ec']['x'] ?? '' ) ) . self::pad32( (string) ( $details['ec']['y'] ?? '' ) ),
		);
	}

	/**
	 * PEM of a raw uncompressed P-256 public key.
	 *
	 * @param string $raw 65 bytes, 0x04 || X || Y.
	 */
	public static function public_pem( string $raw ): string {
		return self::pem( 'PUBLIC KEY', (string) hex2bin( self::SPKI_PREFIX ) . $raw );
	}

	/**
	 * PEM of a raw P-256 private scalar with its public point (SEC1 ECPrivateKey).
	 *
	 * @param string $private_key 32-byte scalar.
	 * @param string $public_key  65-byte public point.
	 */
	public static function private_pem( string $private_key, string $public_key ): string {
		$der = hex2bin( '30770201010420' ) . self::pad32( $private_key ) . hex2bin( 'a00a06082a8648ce3d030107a144034200' ) . $public_key;

		return self::pem( 'EC PRIVATE KEY', $der );
	}

	/**
	 * ECDH shared secret (32 bytes), '' when a key is not a P-256 key.
	 *
	 * @param string $private_key    Own raw private scalar.
	 * @param string $public_key     Own raw public point.
	 * @param string $peer_public Peer's raw public point.
	 */
	public static function ecdh( string $private_key, string $public_key, string $peer_public ): string {
		return self::derive_with( openssl_pkey_get_private( self::private_pem( $private_key, $public_key ) ), $peer_public );
	}

	/**
	 * RFC 8291 §3.3–3.4 key schedule.
	 *
	 * @param string $ecdh_secret ECDH secret.
	 * @param string $auth_secret Subscription's auth secret (16 bytes).
	 * @param string $ua_public   Subscriber's public key.
	 * @param string $as_public   Sender's (ephemeral) public key.
	 * @param string $salt        16 random bytes.
	 * @return array{ikm:string,cek:string,nonce:string}
	 */
	public static function derive( string $ecdh_secret, string $auth_secret, string $ua_public, string $as_public, string $salt ): array {
		$ikm = hash_hkdf( 'sha256', $ecdh_secret, 32, "WebPush: info\x00" . $ua_public . $as_public, $auth_secret );
		$prk = hash_hmac( 'sha256', $ikm, $salt, true );

		return array(
			'ikm'   => $ikm,
			'cek'   => substr( hash_hmac( 'sha256', "Content-Encoding: aes128gcm\x00\x01", $prk, true ), 0, 16 ),
			'nonce' => substr( hash_hmac( 'sha256', "Content-Encoding: nonce\x00\x01", $prk, true ), 0, 12 ),
		);
	}

	/**
	 * Encrypts with given sender keys and salt (deterministic; used by the tests and by encrypt_for()).
	 *
	 * @param string $plaintext   Payload.
	 * @param string $ua_public   Subscriber's public key (p256dh).
	 * @param string $auth_secret Subscriber's auth secret.
	 * @param string $as_private  Sender's private scalar.
	 * @param string $as_public   Sender's public point.
	 * @param string $salt        16 bytes.
	 * @return string Body for Content-Encoding: aes128gcm, '' on failure.
	 */
	public static function encrypt( string $plaintext, string $ua_public, string $auth_secret, string $as_private, string $as_public, string $salt ): string {
		$secret = self::ecdh( $as_private, $as_public, $ua_public );

		return self::seal( $plaintext, $secret, $ua_public, $auth_secret, $as_public, $salt );
	}

	/**
	 * Encrypts for a subscription with a fresh sender key and salt.
	 *
	 * @param string $plaintext   Payload (at most MAX_PAYLOAD bytes).
	 * @param string $ua_public   Subscriber's public key (p256dh, raw).
	 * @param string $auth_secret Subscriber's auth secret (raw).
	 * @return string Body, '' when a key is invalid or the payload too long.
	 */
	public static function encrypt_for( string $plaintext, string $ua_public, string $auth_secret ): string {
		if ( 65 !== strlen( $ua_public ) || 16 !== strlen( $auth_secret ) || strlen( $plaintext ) > self::MAX_PAYLOAD ) {
			return '';
		}
		$key = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name'       => 'prime256v1',
			)
		);
		if ( false === $key ) {
			return '';
		}
		$details   = openssl_pkey_get_details( $key );
		$as_public = "\x04" . self::pad32( (string) ( $details['ec']['x'] ?? '' ) ) . self::pad32( (string) ( $details['ec']['y'] ?? '' ) );

		return self::seal( $plaintext, self::derive_with( $key, $ua_public ), $ua_public, $auth_secret, $as_public, random_bytes( 16 ) );
	}

	/**
	 * VAPID Authorization header (RFC 8292 §3).
	 *
	 * @param string $endpoint Push endpoint (its origin is the audience).
	 * @param string $subject  mailto: or https: contact of the shop.
	 * @param string $private_key  VAPID private key (PEM).
	 * @param string $public_key   VAPID public key (raw).
	 * @param int    $now      Current Unix time.
	 * @return string '' when signing fails.
	 */
	public static function vapid_header( string $endpoint, string $subject, string $private_key, string $public_key, int $now ): string {
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$claims = array(
			'aud' => $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ),
			'exp' => $now + self::JWT_LIFETIME,
			'sub' => $subject,
		);
		$input  = Token::b64(
			(string) wp_json_encode(
				array(
					'typ' => 'JWT',
					'alg' => 'ES256',
				)
			)
		) . '.' . Token::b64( (string) wp_json_encode( $claims, JSON_UNESCAPED_SLASHES ) );
		$der    = '';
		$key    = openssl_pkey_get_private( $private_key );
		if ( false === $key || ! openssl_sign( $input, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		$raw = self::der_to_raw( $der );

		return '' === $raw ? '' : 'vapid t=' . $input . '.' . Token::b64( $raw ) . ', k=' . Token::b64( $public_key );
	}

	/**
	 * ECDSA signature DER → JOSE raw R || S (64 bytes); '' when the DER is malformed.
	 *
	 * @param string $der DER signature.
	 */
	public static function der_to_raw( string $der ): string {
		if ( strlen( $der ) < 8 || "\x30" !== $der[0] ) {
			return '';
		}
		$offset = 2;
		$out    = '';
		for ( $i = 0; $i < 2; $i++ ) {
			if ( ! isset( $der[ $offset + 1 ] ) || "\x02" !== $der[ $offset ] ) {
				return '';
			}
			$length  = ord( $der[ $offset + 1 ] );
			$out    .= self::pad32( ltrim( substr( $der, $offset + 2, $length ), "\x00" ) );
			$offset += 2 + $length;
		}

		return 64 === strlen( $out ) ? $out : '';
	}

	/**
	 * JOSE raw R || S → DER (to check a signature with openssl_verify).
	 *
	 * @param string $raw 64 bytes.
	 */
	public static function raw_to_der( string $raw ): string {
		$int  = static function ( string $bytes ): string {
			$bytes = ltrim( $bytes, "\x00" );
			if ( '' === $bytes || ord( $bytes[0] ) > 0x7f ) {
				$bytes = "\x00" . $bytes;
			}

			return "\x02" . chr( strlen( $bytes ) ) . $bytes;
		};
		$body = $int( substr( $raw, 0, 32 ) ) . $int( substr( $raw, 32, 32 ) );

		return "\x30" . chr( strlen( $body ) ) . $body;
	}

	/**
	 * Header + AES-128-GCM record.
	 *
	 * @param string $plaintext   Payload.
	 * @param string $secret      ECDH secret ('' = failed).
	 * @param string $ua_public   Subscriber's public key.
	 * @param string $auth_secret Auth secret.
	 * @param string $as_public   Sender's public key.
	 * @param string $salt        Salt.
	 */
	private static function seal( string $plaintext, string $secret, string $ua_public, string $auth_secret, string $as_public, string $salt ): string {
		if ( 32 !== strlen( $secret ) ) {
			return '';
		}
		$keys   = self::derive( $secret, $auth_secret, $ua_public, $as_public, $salt );
		$tag    = '';
		$cipher = openssl_encrypt( $plaintext . "\x02", 'aes-128-gcm', $keys['cek'], OPENSSL_RAW_DATA, $keys['nonce'], $tag, '', 16 );
		if ( false === $cipher ) {
			return '';
		}

		return $salt . pack( 'N', self::RECORD_SIZE ) . chr( strlen( $as_public ) ) . $as_public . $cipher . $tag;
	}

	/**
	 * ECDH with an openssl key object.
	 *
	 * @param \OpenSSLAsymmetricKey|false $private_key     Own private key.
	 * @param string                      $peer_public Peer's raw public point.
	 */
	private static function derive_with( $private_key, string $peer_public ): string {
		if ( false === $private_key || 65 !== strlen( $peer_public ) || "\x04" !== $peer_public[0] ) {
			return '';
		}
		$peer = openssl_pkey_get_public( self::public_pem( $peer_public ) );
		if ( false === $peer ) {
			return '';
		}
		$secret = openssl_pkey_derive( $peer, $private_key );

		return false === $secret ? '' : $secret;
	}

	/**
	 * Left-pads to 32 bytes.
	 *
	 * @param string $bytes Big-endian number.
	 */
	private static function pad32( string $bytes ): string {
		return str_pad( $bytes, 32, "\x00", STR_PAD_LEFT );
	}

	/**
	 * PEM armour.
	 *
	 * @param string $label PEM label.
	 * @param string $der   DER bytes.
	 */
	private static function pem( string $label, string $der ): string {
		return '-----BEGIN ' . $label . "-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . '-----END ' . $label . "-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PEM armour of a key.
	}
}
