<?php
/**
 * Hidden login: the rules, with no WordPress calls so they can be unit tested.
 *
 * wp-login.php and /wp-admin/ answer "not found" until the visitor opens the
 * secret address, which hands out a signed, short-lived cookie.
 *
 * @package BlazingSun\Security
 */

declare(strict_types=1);

namespace BlazingSun\Security;

use InvalidArgumentException;

final class LoginGate {

	public const OPTION_ENABLED = 'bs_login_gate_enabled';
	public const OPTION_SLUG    = 'bs_login_gate_slug';
	public const COOKIE         = 'bs_login_gate';

	/** How long the cookie lets a visitor reach the login form. */
	public const LIFETIME_SEC = 12 * 3600;

	public const ALLOW = 'allow';
	public const OPEN  = 'open';
	public const BLOCK = 'block';

	/** wp-login.php actions that ordinary visitors need: protected posts, privacy-request confirmation links. */
	private const PUBLIC_ACTIONS = array( 'postpass', 'confirmaction' );

	/** Addresses an attacker tries first. */
	private const GUESSABLE = array( 'administrator', 'dashboard', 'wordpress', 'login-page', 'admin-login', 'adminlogin', 'user-login', 'backend-login', 'password', '12345678' );

	/**
	 * Cleans a secret address typed by the admin.
	 *
	 * @throws InvalidArgumentException When it cannot be used; the message is shown to the admin.
	 */
	public static function normalize_slug( string $raw ): string {
		$slug = strtolower( trim( $raw, " \t\n\r/" ) );

		if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]{7,63}$/', $slug ) ) {
			throw new InvalidArgumentException( 'Use 8 to 64 characters: letters, numbers, "-" and "_" only.' );
		}
		if ( str_starts_with( $slug, 'wp-' ) || in_array( $slug, self::GUESSABLE, true ) ) {
			throw new InvalidArgumentException( 'This address is too easy to guess. Choose another one.' );
		}

		return $slug;
	}

	public static function generate_slug(): string {
		return bin2hex( random_bytes( 12 ) );
	}

	/** Cookie value: "<expiry>.<signature>". The slug is signed in, so changing the address cancels old cookies. */
	public static function token( int $expires_at, string $slug, string $key ): string {
		return $expires_at . '.' . hash_hmac( 'sha256', $expires_at . '|' . $slug, $key );
	}

	public static function is_valid_token( string $token, int $now, string $slug, string $key ): bool {
		$parts = explode( '.', $token );
		if ( 2 !== count( $parts ) || 1 !== preg_match( '/^[0-9]{1,12}$/', $parts[0] ) ) {
			return false;
		}
		$expires_at = (int) $parts[0];

		return $expires_at >= $now && hash_equals( self::token( $expires_at, $slug, $key ), $token );
	}

	/**
	 * What to do with a request.
	 *
	 * @param array{slug:string, path:string, is_login:bool, is_admin:bool, logged_in:bool, action:string, cookie_valid:bool} $request
	 *        `path` is the request path below the site root; `is_admin` means a wp-admin screen (not admin-ajax / admin-post).
	 * @return string ALLOW, OPEN (the secret address: hand out the cookie) or BLOCK (answer "not found").
	 */
	public static function decide( array $request ): string {
		if ( '' === $request['slug'] ) {
			return self::ALLOW;
		}
		if ( hash_equals( $request['slug'], strtolower( trim( $request['path'], '/' ) ) ) ) {
			return self::OPEN;
		}
		if ( ! $request['is_login'] && ! $request['is_admin'] ) {
			return self::ALLOW;
		}
		if ( $request['logged_in'] || $request['cookie_valid'] ) {
			return self::ALLOW;
		}
		if ( $request['is_login'] && in_array( $request['action'], self::PUBLIC_ACTIONS, true ) ) {
			return self::ALLOW;
		}

		return self::BLOCK;
	}
}
