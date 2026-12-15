<?php
/**
 * REST Search Query Endpoint
 *
 * Fuzzy search for pages/posts using trigram matching.
 * GET /wp-json/blazing-sun/v1/search?q=term&limit=10
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Cache\Attributes\CacheableResponse;
use BlazingSun\Search\SearchService;

class SearchQuery {

	const REST_NAMESPACE = 'blazing-sun/v1';
	const ROUTE          = '/search';

	/**
	 * Register the route.
	 */
	public function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 10,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Handle the search request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	#[CacheableResponse( ttl: 300, group: 'bs_search_results', vary: array( 'q', 'limit' ) )]
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );

		$search_enabled = get_option( 'bs_search_enabled', '1' );
		if ( '0' === $search_enabled || 'off' === $search_enabled ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Search is disabled.', 'blazing-sun' ),
					'data'    => array( 'results' => array() ),
				),
				403
			);
		}

		$query = $request->get_param( 'q' );
		$limit = absint( $request->get_param( 'limit' ) );

		if ( ! is_string( $query ) || '' === trim( $query ) ) {
			return new \WP_REST_Response(
				array(
					'success' => true,
					'data'    => array( 'results' => array() ),
				),
				200
			);
		}

		$limit = $limit > 0 ? min( $limit, 20 ) : 10;

		$results = SearchService::create()->search( $query, $limit );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'results' => $results,
					'query'   => $query,
					'count'   => count( $results ),
				),
			),
			200
		);
	}
}
