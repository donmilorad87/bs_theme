<?php
/**
 * Marker attribute for REST endpoints that opt into the API cache layer.
 *
 * Usage:
 *
 *     #[CacheableResponse(ttl: 300, group: 'bs_search_results', vary: ['q', 'lang'])]
 *     public function handle( WP_REST_Request $request ): WP_REST_Response { ... }
 *
 * The CacheMiddleware reads this attribute via reflection on the route's
 * registered callback. Endpoints without the attribute are never cached.
 * The attribute is documented in README.md → Cache → REST API cache.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Attributes;

use Attribute;

#[Attribute( Attribute::TARGET_METHOD )]
final class CacheableResponse {

	/**
	 * @param int          $ttl   Cache TTL in seconds.
	 * @param string       $group Cache group; choose from the project taxonomy.
	 * @param list<string> $vary  Request param names that should produce
	 *                            distinct cache entries (alongside route + lang).
	 * @param list<string> $methods HTTP methods to cache. Defaults to GET only.
	 */
	public function __construct(
		public readonly int $ttl = 300,
		public readonly string $group = 'bs_rest_default',
		public readonly array $vary = array(),
		public readonly array $methods = array( 'GET' ),
	) {}
}
