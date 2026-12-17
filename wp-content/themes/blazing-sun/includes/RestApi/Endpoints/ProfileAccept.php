<?php
/**
 * REST Profile Accept Endpoint
 *
 * The signed-in user accepts the current terms and privacy policy versions
 * (re-acceptance notice after a new version, spec §3.5).
 * POST /wp-json/blazing-sun-auth/v1/profile/accept
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\Policies;
use BlazingSun\RestApi\RateLimiter;

class ProfileAccept {

	use RateLimiter;

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/accept';

	public function __construct( private Policies $policies ) {}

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
		if ( true !== rest_sanitize_boolean( $request->get_param( 'accept' ) ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Please tick the box to accept.', 'blazing-sun' ),
				),
				400
			);
		}
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__HTTP_USER_AGENT__ -- stored as proof of acceptance; REST answers are not cached.
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ok    = $this->policies->accept_current( $user_id, $this->get_client_ip(), $agent );

		return new \WP_REST_Response(
			array(
				'success' => $ok,
				'data'    => array( 'missing' => $this->policies->missing( $user_id ) ),
			),
			$ok ? 200 : 500
		);
	}
}
