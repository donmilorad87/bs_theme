<?php
/**
 * URL patterns of the store pages (product, category, manufacturer, supplier).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use InvalidArgumentException;

/**
 * A pattern is literal text plus keywords in braces: {rewrite}, or {prefix:keyword:suffix} where prefix and
 * suffix are only printed when the keyword has a value — {categories:/}{rewrite} gives "shoes/red-boot" or "red-boot".
 * The patterns are kept in the BS_ROUTE_<route>_rule settings; the storefront matches and builds URLs with this class.
 */
final class RouteRules {

	/** Keywords each route may use, with what a value may contain. */
	public const KEYWORDS = array(
		'product'      => array(
			'id'           => '[0-9]+',
			'rewrite'      => '[_a-zA-Z0-9\pL\pS-]+',
			'ean13'        => '[0-9\pL]*',
			'category'     => '[_a-zA-Z0-9\pL-]*',
			'categories'   => '[/_a-zA-Z0-9\pL-]*',
			'reference'    => '[_a-zA-Z0-9\pL-]*',
			'manufacturer' => '[_a-zA-Z0-9\pL-]*',
			'supplier'     => '[_a-zA-Z0-9\pL-]*',
		),
		'category'     => array(
			'id'         => '[0-9]+',
			'rewrite'    => '[_a-zA-Z0-9\pL\pS-]+',
			'categories' => '[/_a-zA-Z0-9\pL-]*',
		),
		'manufacturer' => array(
			'id'      => '[0-9]+',
			'rewrite' => '[_a-zA-Z0-9\pL\pS-]+',
		),
		'supplier'     => array(
			'id'      => '[0-9]+',
			'rewrite' => '[_a-zA-Z0-9\pL\pS-]+',
		),
	);

	/** One keyword: optional "prefix:", the keyword, optional ":suffix". */
	private const TOKEN = '#\{(?:([^{}:]*):)?([a-z0-9_]+)(?::([^{}]*))?\}#';

	/** Keywords that identify the page; a pattern needs at least one. */
	private const IDENTIFIERS = array( 'id', 'rewrite' );

	/**
	 * Whether a pattern can be used for a route.
	 *
	 * @param string $route Route: product, category, manufacturer or supplier.
	 * @param string $rule  Pattern.
	 */
	public static function is_valid( string $route, string $rule ): bool {
		if ( ! isset( self::KEYWORDS[ $route ] ) ) {
			return false;
		}
		preg_match_all( self::TOKEN, $rule, $matches );
		$keys    = $matches[2];
		$literal = (string) preg_replace( self::TOKEN, '', $rule );

		return array() === array_diff( $keys, array_keys( self::KEYWORDS[ $route ] ) )
			&& count( $keys ) === count( array_unique( $keys ) )
			&& array() !== array_intersect( $keys, self::IDENTIFIERS )
			&& 1 === preg_match( '#^[a-zA-Z0-9/_.-]*$#', $literal )
			&& 1 === preg_match( '#^[a-zA-Z0-9/_.-]*$#', implode( '', array_merge( $matches[1], $matches[3] ) ) );
	}

	/**
	 * Regular expression matching a URL path (without the store base) against a pattern; keywords are named groups.
	 *
	 * @param string $route Route.
	 * @param string $rule  Pattern.
	 * @throws InvalidArgumentException When the pattern is not valid for the route.
	 */
	public static function regex( string $route, string $rule ): string {
		if ( ! self::is_valid( $route, $rule ) ) {
			throw new InvalidArgumentException( esc_html( 'Invalid ' . $route . ' URL pattern: ' . $rule ) );
		}
		preg_match_all( self::TOKEN, $rule, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		$regex  = '';
		$offset = 0;
		foreach ( $matches as $match ) {
			$regex .= preg_quote( substr( $rule, $offset, $match[0][1] - $offset ), '#' );
			$offset = $match[0][1] + strlen( $match[0][0] );
			$key    = $match[2][0];
			$inner  = preg_quote( $match[1][0] ?? '', '#' ) . '(?P<' . $key . '>' . self::KEYWORDS[ $route ][ $key ] . ')' . preg_quote( $match[3][0] ?? '', '#' );
			$regex .= in_array( $key, self::IDENTIFIERS, true ) ? $inner : '(?:' . $inner . ')?';
		}

		return '#^' . $regex . preg_quote( substr( $rule, $offset ), '#' ) . '$#u';
	}

	/**
	 * URL path of a page: the pattern with its keywords filled in. A keyword without a value is left out with its prefix and suffix.
	 *
	 * @param string                $rule   Pattern.
	 * @param array<string,mixed>   $values Keyword => value.
	 */
	public static function build( string $rule, array $values ): string {
		return (string) preg_replace_callback(
			self::TOKEN,
			static function ( array $token ) use ( $values ): string {
				$value = (string) ( is_scalar( $values[ $token[2] ] ?? null ) ? $values[ $token[2] ] : '' );
				if ( '' === $value ) {
					return '';
				}

				return $token[1] . str_replace( '%2F', '/', rawurlencode( $value ) ) . ( $token[3] ?? '' );
			},
			$rule
		);
	}

	/**
	 * Whether a store base slug is usable: lower-case letters, digits and hyphens.
	 *
	 * @param string $slug Slug, e.g. shop.
	 */
	public static function is_valid_slug( string $slug ): bool {
		return 1 === preg_match( '/^[a-z0-9-]+$/', $slug );
	}
}
