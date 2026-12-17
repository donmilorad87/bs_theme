<?php
/**
 * REST Privacy Request Verification
 *
 * The link in the verification email: confirms the request once, then
 * sends the person to the privacy request page with the result.
 * GET /wp-json/blazing-sun/v1/gdpr/request/verify?token=…
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\GdprSchema;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\RequestService;

class GdprRequestVerify {

	const REST_NAMESPACE = 'blazing-sun/v1';
	const ROUTE          = '/gdpr/request/verify';

	public function __construct( private RequestService $requests ) {}

	public function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( GdprSettings::class, 'enabled' ),
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$verified = null !== $this->requests->verify( (string) $request->get_param( 'token' ) );
		$page     = (int) get_option( GdprSchema::REQUEST_PAGE_OPTION, 0 );
		$base     = $page > 0 ? (string) get_permalink( $page ) : home_url( '/' );
		$response = new \WP_REST_Response( null, 302 );
		$response->header( 'Location', add_query_arg( 'bs_request', $verified ? 'verified' : 'invalid', $base ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}
}
