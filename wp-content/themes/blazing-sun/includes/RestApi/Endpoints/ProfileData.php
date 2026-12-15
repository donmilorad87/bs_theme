<?php
/**
 * REST Profile Data Endpoint
 *
 * Returns everything the site stores about the signed-in user
 * (GDPR right of access and data portability).
 * GET /wp-json/blazing-sun-auth/v1/profile/data
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\PersonalData;

class ProfileData {

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/data';

	public function __construct( private PersonalData $personal_data ) {}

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
				'permission_callback' => 'bs_jwt_or_cookie_permission_check',
			)
		);
	}

	/**
	 * Handle the request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );

		$user = get_user_by( 'id', get_current_user_id() );
		if ( ! $user ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'User not found.', 'blazing-sun' ),
				),
				404
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'exported_at' => gmdate( 'c' ),
					'groups'      => $this->personal_data->export_all( (string) $user->user_email ),
				),
			),
			200
		);
	}
}
