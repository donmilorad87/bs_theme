<?php
/**
 * REST Profile Details Endpoint
 *
 * Saves the signed-in user's personal details (Art. 16): full name, phone,
 * address, additional information and the marketing opt-in.
 * POST /wp-json/blazing-sun-auth/v1/profile/details
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\ProfileDetails;

class ProfileDetailsUpdate {

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/details';

	public function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => 'bs_jwt_or_cookie_permission_check',
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$raw     = array();
		foreach ( array_merge( array_keys( ProfileDetails::FIELDS ), array( 'marketing_opt_in' ) ) as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				$raw[ $field ] = $request->get_param( $field );
			}
		}
		ProfileDetails::save( $user_id, $raw );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Your details have been saved.', 'blazing-sun' ),
				'data'    => ProfileDetails::get( $user_id ),
			),
			200
		);
	}
}
