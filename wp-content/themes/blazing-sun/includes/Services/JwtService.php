<?php

namespace BlazingSun\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;

class JwtService {

	const ALGORITHM     = 'HS256';
	const MAX_TOKEN_LEN = 4096;
	/** HS256 needs a 256-bit key; firebase/php-jwt 7 throws on anything shorter. */
	const MIN_SECRET_LEN = 32;

	/** @var array|null Cached config from options. */
	private $config_cache = null;

	/**
	 * Load and cache JWT config from the bs_jwt_auth option.
	 *
	 * @return array Config array with defaults applied.
	 */
	private function get_config() {
		if ( null !== $this->config_cache ) {
			return $this->config_cache;
		}

		$raw    = get_option( 'bs_jwt_auth', '{}' );
		$config = json_decode( $raw, true );

		if ( ! is_array( $config ) ) {
			$config = array();
		}

		if ( ! isset( $config['secret'] ) ) {
			$config['secret'] = '';
		}

		if ( ! isset( $config['enabled'] ) ) {
			$config['enabled'] = true;
		}

		if ( ! isset( $config['expiration_hours'] ) ) {
			$config['expiration_hours'] = 24;
		}

		assert( is_array( $config ), 'JWT config must be an array' );

		$this->config_cache = $config;
		return $config;
	}

	/**
	 * Issue a JWT for an authenticated user.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string|false JWT string or false on failure.
	 */
	public function issue( $user_id ) {
		assert( is_int( $user_id ) && $user_id > 0, 'User ID must be a positive integer' );

		$secret = $this->get_secret();

		if ( false === $secret ) {
			return false;
		}

		$expiration_hours = (int) $this->get_config()['expiration_hours'];
		$now              = time();

		$payload = array(
			'iss'     => get_site_url(),
			'iat'     => $now,
			'exp'     => $now + ( $expiration_hours * 3600 ),
			'user_id' => $user_id,
			'pwf'     => $this->password_fragment( $user_id ),
		);

		assert( is_array( $payload ), 'Payload must be an array' );

		return JWT::encode( $payload, $secret, self::ALGORITHM );
	}

	/**
	 * Fingerprint of the user's current password hash.
	 *
	 * Stored in every login token and compared on each request, so a
	 * password change or reset makes all older tokens invalid.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string 16 hex characters, or '' when JWT is not configured.
	 */
	public function password_fragment( $user_id ) {
		$secret = $this->get_secret();

		if ( false === $secret ) {
			return '';
		}

		$user = get_user_by( 'id', $user_id );
		$hash = $user ? (string) $user->user_pass : '';

		return substr( hash_hmac( 'sha256', $hash, $secret ), 0, 16 );
	}

	/**
	 * Issue a short-lived reset token.
	 *
	 * @param string $email       User email.
	 * @param int    $ttl_minutes Token lifetime in minutes.
	 * @return string|false JWT string or false on failure.
	 */
	public function issue_reset_token( $email, $ttl_minutes = 10 ) {
		assert( is_string( $email ) && strlen( $email ) > 0, 'Email must be non-empty' );
		assert( is_int( $ttl_minutes ) && $ttl_minutes > 0, 'TTL must be positive' );

		$secret = $this->get_secret();

		if ( false === $secret ) {
			return false;
		}

		$now  = time();
		$user = get_user_by( 'email', $email );

		$payload = array(
			'iss'     => get_site_url(),
			'iat'     => $now,
			'exp'     => $now + ( $ttl_minutes * 60 ),
			'email'   => $email,
			'purpose' => 'password_reset',
			// Bound to the current password hash: the token dies with the first successful reset.
			'pwf'     => $user ? $this->password_fragment( (int) $user->ID ) : '',
		);

		return JWT::encode( $payload, $secret, self::ALGORITHM );
	}

	/**
	 * Verify and decode a JWT.
	 *
	 * @param string $token JWT string.
	 * @return object|false Decoded payload or false on failure.
	 */
	public function verify( $token ) {
		assert( is_string( $token ), 'Token must be a string' );

		if ( strlen( $token ) > self::MAX_TOKEN_LEN ) {
			return false;
		}

		$secret = $this->get_secret();

		if ( false === $secret ) {
			return false;
		}

		try {
			$decoded = JWT::decode( $token, new Key( $secret, self::ALGORITHM ) );
			assert( is_object( $decoded ), 'Decoded token must be an object' );
			return $decoded;
		} catch ( ExpiredException $e ) {
			return false;
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Get the JWT secret from options.
	 *
	 * @return string|false Secret key or false if not configured.
	 */
	private function get_secret() {
		$config = $this->get_config();

		if ( empty( $config['enabled'] ) ) {
			return false;
		}

		$secret = $config['secret'];

		if ( empty( $secret ) || strlen( $secret ) < self::MIN_SECRET_LEN ) {
			bs_debug_log( 'JwtService: secret is not configured or too short.' );
			return false;
		}

		assert( is_string( $secret ), 'Secret must be a string' );

		return $secret;
	}
}
