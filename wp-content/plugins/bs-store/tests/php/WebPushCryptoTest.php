<?php
/**
 * Tests of Notify\WebPushCrypto against RFC 8291 Appendix A (aes128gcm payload encryption) and RFC 8292 (VAPID).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Notify\Token;
use BlazingSun\Store\Notify\WebPushCrypto;
use PHPUnit\Framework\TestCase;

final class WebPushCryptoTest extends TestCase {

	/** RFC 8291 Appendix A, base64url, wrapped lines joined. */
	private const PLAINTEXT   = 'V2hlbiBJIGdyb3cgdXAsIEkgd2FudCB0byBiZSBhIHdhdGVybWVsb24';
	private const AS_PUBLIC   = 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';
	private const AS_PRIVATE  = 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw';
	private const UA_PUBLIC   = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
	private const UA_PRIVATE  = 'q1dXpw3UpT5VOmu_cf_v6ih07Aems3njxI-JWgLcM94';
	private const SALT        = 'DGv6ra1nlYgDCS1FRnbzlw';
	private const AUTH_SECRET = 'BTBZMqHH6r4Tts7J_aSIgg';
	private const ECDH_SECRET = 'kyrL1jIIOHEzg3sM2ZWRHDRB62YACZhhSlknJ672kSs';
	private const IKM         = 'S4lYMb_L0FxCeq0WhDx813KgSYqU26kOyzWUdsXYyrg';
	private const CEK         = 'oIhVW04MRdy2XN9CiKLxTg';
	private const NONCE       = '4h_95klXJ5E_qnoN';
	private const BODY        = 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN';

	private static function raw( string $b64 ): string {
		return Token::unb64( $b64 );
	}

	public function test_ecdh_matches_the_rfc_from_both_sides(): void {
		$this->assertSame( self::ECDH_SECRET, Token::b64( WebPushCrypto::ecdh( self::raw( self::AS_PRIVATE ), self::raw( self::AS_PUBLIC ), self::raw( self::UA_PUBLIC ) ) ) );
		$this->assertSame( self::ECDH_SECRET, Token::b64( WebPushCrypto::ecdh( self::raw( self::UA_PRIVATE ), self::raw( self::UA_PUBLIC ), self::raw( self::AS_PUBLIC ) ) ) );
	}

	public function test_key_derivation_matches_the_rfc(): void {
		$keys = WebPushCrypto::derive( self::raw( self::ECDH_SECRET ), self::raw( self::AUTH_SECRET ), self::raw( self::UA_PUBLIC ), self::raw( self::AS_PUBLIC ), self::raw( self::SALT ) );
		$this->assertSame( self::IKM, Token::b64( $keys['ikm'] ) );
		$this->assertSame( self::CEK, Token::b64( $keys['cek'] ) );
		$this->assertSame( self::NONCE, Token::b64( $keys['nonce'] ) );
	}

	public function test_encrypted_body_is_the_rfc_body(): void {
		$body = WebPushCrypto::encrypt( self::raw( self::PLAINTEXT ), self::raw( self::UA_PUBLIC ), self::raw( self::AUTH_SECRET ), self::raw( self::AS_PRIVATE ), self::raw( self::AS_PUBLIC ), self::raw( self::SALT ) );
		$this->assertSame( self::BODY, Token::b64( $body ) );
	}

	public function test_a_fresh_encryption_decrypts_with_the_subscriber_key(): void {
		$body = WebPushCrypto::encrypt_for( 'Hello čitaoče', self::raw( self::UA_PUBLIC ), self::raw( self::AUTH_SECRET ) );
		$salt = substr( $body, 0, 16 );
		$as   = substr( $body, 21, 65 );
		$this->assertSame( 4096, unpack( 'N', substr( $body, 16, 4 ) )[1] );
		$this->assertSame( 65, ord( $body[20] ) );
		$keys  = WebPushCrypto::derive( WebPushCrypto::ecdh( self::raw( self::UA_PRIVATE ), self::raw( self::UA_PUBLIC ), $as ), self::raw( self::AUTH_SECRET ), self::raw( self::UA_PUBLIC ), $as, $salt );
		$data  = substr( $body, 86 );
		$plain = openssl_decrypt( substr( $data, 0, -16 ), 'aes-128-gcm', $keys['cek'], OPENSSL_RAW_DATA, $keys['nonce'], substr( $data, -16 ) );
		$this->assertSame( "Hello čitaoče\x02", $plain );
	}

	public function test_a_bad_subscriber_key_is_refused(): void {
		$this->assertSame( '', WebPushCrypto::encrypt_for( 'x', 'not a key', self::raw( self::AUTH_SECRET ) ) );
		$this->assertSame( '', WebPushCrypto::encrypt_for( 'x', self::raw( self::UA_PUBLIC ), 'short' ) );
	}

	public function test_generated_vapid_keys_sign_a_jwt_that_verifies(): void {
		$keys = WebPushCrypto::generate_keys();
		$this->assertSame( 65, strlen( $keys['public'] ) );
		$this->assertSame( "\x04", $keys['public'][0] );
		$header = WebPushCrypto::vapid_header( 'https://fcm.googleapis.com/fcm/send/abc', 'mailto:shop@example.com', $keys['private'], $keys['public'], 1000 );
		$this->assertSame( 1, preg_match( '/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $header, $m ) );
		$this->assertSame( Token::b64( $keys['public'] ), $m[4] );
		$this->assertSame(
			array(
				'typ' => 'JWT',
				'alg' => 'ES256',
			),
			json_decode( Token::unb64( $m[1] ), true )
		);
		$claims = json_decode( Token::unb64( $m[2] ), true );
		$this->assertSame( 'https://fcm.googleapis.com', $claims['aud'] );
		$this->assertSame( 1000 + 12 * 3600, $claims['exp'] );
		$this->assertSame( 'mailto:shop@example.com', $claims['sub'] );
		$raw = Token::unb64( $m[3] );
		$this->assertSame( 64, strlen( $raw ) );
		$public = openssl_pkey_get_public( WebPushCrypto::public_pem( $keys['public'] ) );
		$this->assertSame( 1, openssl_verify( $m[1] . '.' . $m[2], WebPushCrypto::raw_to_der( $raw ), $public, OPENSSL_ALGO_SHA256 ) );
	}
}
