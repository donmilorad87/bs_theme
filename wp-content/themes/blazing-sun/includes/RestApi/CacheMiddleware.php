<?php
/**
 * REST API response cache middleware.
 *
 * Wraps every dispatched REST route. If the route's callback declares
 * #[CacheableResponse], the middleware:
 *
 *  - On GET (or other declared methods), with no X-BS-Cache-Bypass header:
 *      • read from cache; on hit, short-circuit with X-BS-Cache: HIT
 *      • on miss, run the handler and store the response in cache
 *        with X-BS-Cache: MISS
 *
 *  - With X-BS-Cache-Bypass: 1, the cache is skipped on the read path
 *    but the fresh response IS still written back (a "refresh" semantic).
 *    Response carries X-BS-Cache: BYPASS.
 *
 *  - For non-GET methods or routes without the attribute, the middleware
 *    is a no-op.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\RestApi;

use BlazingSun\Cache\Attributes\CacheableResponse;
use ReflectionFunction;
use ReflectionMethod;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class CacheMiddleware {

	public const BYPASS_HEADER = 'X-BS-Cache-Bypass';

	public const STATUS_HEADER = 'X-BS-Cache';

	private const CACHE_GROUP_DEFAULT = 'bs_rest_default';

	public static function register(): void {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'maybe_serve_cached' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'maybe_store_response' ), 10, 3 );
	}

	/**
	 * Short-circuit dispatch with a cached response.
	 *
	 * Returns the cached WP_REST_Response on hit, or null to let normal
	 * dispatch proceed.
	 */
	public static function maybe_serve_cached( mixed $result, WP_REST_Server $server, WP_REST_Request $request ): mixed {
		if ( null !== $result ) {
			/* Another filter already short-circuited; respect it. */
			return $result;
		}
		$attribute = self::resolve_attribute( $server, $request );
		if ( null === $attribute ) {
			return null;
		}
		if ( ! self::method_matches( $request, $attribute ) ) {
			return null;
		}
		if ( self::is_bypassed( $request ) ) {
			/* Mark for store-on-write but don't read. */
			$request->set_param( '_bs_cache_bypass', '1' );
			$request->set_param( '_bs_cache_attr', $attribute );
			return null;
		}
		$cache_key = self::cache_key( $request, $attribute );
		$cached    = wp_cache_get( $cache_key, $attribute->group );
		if ( false === $cached || ! is_array( $cached ) || ! isset( $cached['data'], $cached['status'], $cached['headers'] ) ) {
			$request->set_param( '_bs_cache_attr', $attribute );
			return null;
		}
		$response = new WP_REST_Response( $cached['data'], (int) $cached['status'] );
		foreach ( (array) $cached['headers'] as $h => $v ) {
			$response->header( (string) $h, (string) $v, true );
		}
		$response->header( self::STATUS_HEADER, 'HIT', true );
		return $response;
	}

	/**
	 * Store the fresh response in cache.
	 */
	public static function maybe_store_response( WP_REST_Response $response, WP_REST_Server $server, WP_REST_Request $request ): WP_REST_Response {
		$attribute = $request->get_param( '_bs_cache_attr' );
		if ( ! $attribute instanceof CacheableResponse ) {
			return $response;
		}
		if ( ! self::method_matches( $request, $attribute ) ) {
			return $response;
		}
		if ( $response->is_error() ) {
			$response->header( self::STATUS_HEADER, 'SKIP', true );
			return $response;
		}
		if ( $response->get_status() < 200 || $response->get_status() >= 300 ) {
			$response->header( self::STATUS_HEADER, 'SKIP', true );
			return $response;
		}

		$bypassed = '1' === (string) $request->get_param( '_bs_cache_bypass' );
		$key      = self::cache_key( $request, $attribute );
		$payload  = array(
			'data'    => $response->get_data(),
			'status'  => $response->get_status(),
			'headers' => self::strip_internal_headers( $response->get_headers() ),
		);
		wp_cache_set( $key, $payload, $attribute->group, max( 1, $attribute->ttl ) );

		$response->header( self::STATUS_HEADER, $bypassed ? 'BYPASS' : 'MISS', true );
		return $response;
	}

	/**
	 * Pull the #[CacheableResponse] attribute off the route's PHP callback.
	 */
	private static function resolve_attribute( WP_REST_Server $server, WP_REST_Request $request ): ?CacheableResponse {
		$route_data = self::find_route_handler( $server, $request );
		if ( null === $route_data ) {
			return null;
		}
		$callback = $route_data['callback'] ?? null;
		if ( null === $callback || ! is_callable( $callback ) ) {
			return null;
		}

		$attrs = array();
		try {
			if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
				$ref   = new ReflectionMethod( $callback[0], (string) $callback[1] );
				$attrs = $ref->getAttributes( CacheableResponse::class );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref   = new ReflectionMethod( $callback, '__invoke' );
				$attrs = $ref->getAttributes( CacheableResponse::class );
			} elseif ( is_string( $callback ) && function_exists( $callback ) ) {
				$ref   = new ReflectionFunction( $callback );
				$attrs = $ref->getAttributes( CacheableResponse::class );
			}
		} catch ( \Throwable ) {
			return null;
		}

		if ( empty( $attrs ) ) {
			return null;
		}
		$instance = $attrs[0]->newInstance();
		return $instance instanceof CacheableResponse ? $instance : null;
	}

	/**
	 * Walk the registered routes and return the matching handler config.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function find_route_handler( WP_REST_Server $server, WP_REST_Request $request ): ?array {
		$route  = (string) $request->get_route();
		$method = (string) $request->get_method();
		$routes = $server->get_routes();
		if ( ! isset( $routes[ $route ] ) ) {
			return null;
		}
		foreach ( $routes[ $route ] as $handler ) {
			if ( ! is_array( $handler ) ) {
				continue;
			}
			$methods = (array) ( $handler['methods'] ?? array() );
			$allowed = array();
			foreach ( $methods as $key => $value ) {
				if ( is_string( $key ) ) {
					$allowed[] = strtoupper( $key );
				} else {
					$allowed[] = strtoupper( (string) $value );
				}
			}
			if ( in_array( $method, $allowed, true ) ) {
				return $handler;
			}
		}
		return null;
	}

	private static function method_matches( WP_REST_Request $request, CacheableResponse $attribute ): bool {
		return in_array( strtoupper( (string) $request->get_method() ), array_map( 'strtoupper', $attribute->methods ), true );
	}

	private static function is_bypassed( WP_REST_Request $request ): bool {
		$header = (string) $request->get_header( self::BYPASS_HEADER );
		if ( '' === $header ) {
			return false;
		}
		return in_array( strtolower( trim( $header ) ), array( '1', 'true', 'yes', 'on' ), true );
	}

	private static function cache_key( WP_REST_Request $request, CacheableResponse $attribute ): string {
		$parts = array(
			'route'  => (string) $request->get_route(),
			'method' => strtoupper( (string) $request->get_method() ),
			'lang'   => function_exists( 'bs_get_current_language' ) ? bs_get_current_language() : '',
		);
		foreach ( $attribute->vary as $field ) {
			$parts[ 'v_' . $field ] = (string) $request->get_param( $field );
		}
		ksort( $parts );
		$encoded = wp_json_encode( $parts );
		if ( false === $encoded || '' === $encoded ) {
			$encoded = serialize( $parts );
		}
		return 'bs_rest:' . md5( $encoded );
	}

	/**
	 * @param array<string, string> $headers
	 * @return array<string, string>
	 */
	private static function strip_internal_headers( array $headers ): array {
		unset( $headers[ self::STATUS_HEADER ], $headers[ self::BYPASS_HEADER ] );
		return $headers;
	}
}
