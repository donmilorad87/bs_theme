<?php
/**
 * The security decisions of the headless store API, as pure functions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Api;

use BlazingSun\Store\Service\CheckoutRules;

/**
 * No WordPress state here: Controller\Api\ApiAccess collects the facts of a request and asks these functions.
 *
 * Rules (switch BS_API_HEADLESS):
 * - switch off: every change needs the REST nonce, the cart is the cookie's (the store as before);
 * - switch on: a request that carries a browser cookie (WordPress login or the cart cookie) still needs the nonce;
 *   a request without them identifies itself with "Authorization: Bearer" and/or "X-BS-Cart" and needs none —
 *   a browser never adds those headers on its own, so another site cannot forge such a request.
 */
final class ApiPolicy {

	/** Largest page a list route returns. */
	public const MAX_PER_PAGE = 100;

	/** Request headers a client of another origin may send. */
	public const ALLOWED_HEADERS = array( 'Authorization', 'Content-Type', 'X-BS-Cart', 'X-WP-Nonce' );

	/** Response headers a client of another origin may read. */
	public const EXPOSED_HEADERS = array( 'X-BS-Cart', 'X-WP-Total', 'X-WP-TotalPages' );

	/** Schemes a return address may never use, even when listed. */
	private const FORBIDDEN_SCHEMES = array( 'javascript', 'data', 'vbscript', 'file' );

	/**
	 * Whether a request that changes something may run.
	 *
	 * @param bool $headless Switch BS_API_HEADLESS.
	 * @param bool $cookies  Whether the request carries a browser cookie (WordPress login or cart).
	 * @param bool $nonce_ok Whether it carries a valid REST nonce.
	 */
	public static function change_allowed( bool $headless, bool $cookies, bool $nonce_ok ): bool {
		return $nonce_ok || ( $headless && ! $cookies );
	}

	/**
	 * Whether the request is the storefront's (cart in the cookie) rather than an app's (cart in X-BS-Cart).
	 * The storefront script always sends the nonce, an app never has one.
	 *
	 * @param bool $headless   Switch BS_API_HEADLESS.
	 * @param bool $cookies    Whether the request carries a browser cookie.
	 * @param bool $sent_nonce Whether it sends X-WP-Nonce.
	 */
	public static function cookie_mode( bool $headless, bool $cookies, bool $sent_nonce ): bool {
		return ! $headless || $cookies || $sent_nonce;
	}

	/**
	 * Value naming the cart ("<id_cart>:<secure_key>"): the cookie's in cookie mode, the header's otherwise.
	 *
	 * @param bool   $cookie_mode cookie_mode().
	 * @param string $cookie      Cart cookie.
	 * @param string $header      X-BS-Cart header.
	 */
	public static function cart_value( bool $cookie_mode, string $cookie, string $header ): string {
		return $cookie_mode ? $cookie : $header;
	}

	/**
	 * Whether an Authorization header carries a bearer token.
	 *
	 * @param string $authorization Header value.
	 */
	public static function is_bearer( string $authorization ): bool {
		return str_starts_with( $authorization, 'Bearer ' ) && strlen( $authorization ) > 7;
	}

	/**
	 * Entries of a setting written one per line (or comma separated), without blanks and repeats.
	 *
	 * @param string $setting Setting value.
	 * @return string[]
	 */
	public static function split_list( string $setting ): array {
		$parts = preg_split( '/[\s,]+/', $setting );

		return array_values( array_unique( array_filter( false === $parts ? array() : $parts, static fn( string $part ): bool => '' !== $part ) ) );
	}

	/**
	 * An origin as "scheme://host[:port]" in lower case; '' when it is not an http(s) origin.
	 *
	 * @param string $origin Origin header or setting entry.
	 */
	public static function normalise_origin( string $origin ): string {
		$parts = wp_parse_url( strtolower( trim( $origin ) ) );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
			return '';
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) || ! in_array( $parts['path'] ?? '', array( '', '/' ), true ) ) {
			return '';
		}

		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
	}

	/**
	 * Whether another site's origin may read the API (setting BS_API_ALLOWED_ORIGINS). Never a wildcard.
	 *
	 * @param string   $origin  Origin header.
	 * @param string[] $allowed Listed origins.
	 */
	public static function origin_allowed( string $origin, array $allowed ): bool {
		$origin = self::normalise_origin( $origin );
		if ( '' === $origin ) {
			return false;
		}
		foreach ( $allowed as $entry ) {
			if ( self::normalise_origin( (string) $entry ) === $origin ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a BS_API_ALLOWED_ORIGINS value lists only real origins (setting check; empty is fine).
	 *
	 * @param string $setting Setting value.
	 */
	public static function origins_valid( string $setting ): bool {
		foreach ( self::split_list( $setting ) as $entry ) {
			if ( '' === self::normalise_origin( $entry ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a BS_API_RETURN_URLS value lists only usable prefixes: a scheme that is not a script scheme, and for
	 * http(s) a host (setting check; empty is fine).
	 *
	 * @param string $setting Setting value.
	 */
	public static function return_prefixes_valid( string $setting ): bool {
		foreach ( self::split_list( $setting ) as $entry ) {
			$scheme = strtolower( (string) strstr( $entry, ':', true ) );
			if ( 1 !== preg_match( '/^[a-z][a-z0-9+.-]*$/', $scheme ) || in_array( $scheme, self::FORBIDDEN_SCHEMES, true ) || ( in_array( $scheme, array( 'http', 'https' ), true ) && '' === (string) wp_parse_url( $entry, PHP_URL_HOST ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether an app's own return address after a payment is allowed (setting BS_API_RETURN_URLS): it starts with a
	 * listed prefix, and the prefix ends where a path, query or fragment starts — so "https://shop.test" never lets
	 * "https://shop.test.evil.example" or "https://shop.test@evil.example" through.
	 *
	 * @param string   $url      Address sent by the app.
	 * @param string[] $prefixes Listed prefixes.
	 */
	public static function return_url_allowed( string $url, array $prefixes ): bool {
		if ( '' === $url || 1 === preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return false;
		}
		$scheme = strtolower( (string) strstr( $url, ':', true ) );
		if ( '' === $scheme || in_array( $scheme, self::FORBIDDEN_SCHEMES, true ) ) {
			return false;
		}
		foreach ( $prefixes as $prefix ) {
			$prefix = (string) $prefix;
			if ( '' === $prefix || ! str_starts_with( $url, $prefix ) ) {
				continue;
			}
			$next = substr( $url, strlen( $prefix ), 1 );
			if ( '' === $next || in_array( substr( $prefix, -1 ), array( '/', '?', '#', '&' ), true ) || in_array( $next, array( '/', '?', '#' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Page number and page size within bounds.
	 *
	 * @param int $page     Asked page.
	 * @param int $per_page Asked size.
	 * @return array{0:int,1:int}
	 */
	public static function paging( int $page, int $per_page ): array {
		return array( max( 1, $page ), max( 1, min( self::MAX_PER_PAGE, $per_page ) ) );
	}

	/**
	 * Number of pages for a total.
	 *
	 * @param int $total    Rows.
	 * @param int $per_page Page size.
	 */
	public static function total_pages( int $total, int $per_page ): int {
		return (int) ceil( max( 0, $total ) / max( 1, $per_page ) );
	}

	/**
	 * Everything that still keeps the order from being placed, in checkout order (codes of
	 * CheckoutRules::place_refusal(); "tos" while the terms must be accepted with the order).
	 *
	 * @param array<string,mixed> $facts CheckoutService::facts().
	 * @return string[]
	 */
	public static function missing( array $facts ): array {
		if ( empty( $facts['has_items'] ) ) {
			return array( 'empty' );
		}
		$checks = array(
			'stock'    => ! empty( $facts['stock_errors'] ),
			'minimum'  => ! empty( $facts['below_minimum'] ),
			'customer' => empty( $facts['has_customer'] ),
			'address'  => empty( $facts['addresses_ok'] ),
			'carrier'  => empty( $facts['is_virtual'] ) && empty( $facts['carrier_ok'] ),
			'tos'      => ! empty( $facts['tos_required'] ),
		);

		return array_keys( array_filter( $checks ) );
	}

	/**
	 * Message of a missing() code for the customer.
	 *
	 * @param string $code Code.
	 */
	public static function missing_message( string $code ): string {
		return CheckoutRules::refusal_message( $code );
	}
}
