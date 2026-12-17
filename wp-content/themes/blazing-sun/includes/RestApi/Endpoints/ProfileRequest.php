<?php
/**
 * REST Profile Request Endpoint
 *
 * A signed-in user asks for restriction, objection, rectification of data
 * they cannot edit themselves, or something else (Art. 16, 18, 21). Export
 * and erasure are self-service on the profile page, so not offered here.
 * POST /wp-json/blazing-sun-auth/v1/profile/requests
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\RequestService;
use BlazingSun\RestApi\RateLimiter;

class ProfileRequest {

	use RateLimiter;

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/requests';
	const MAX_ATTEMPTS   = 5;
	const WINDOW_SEC     = 3600;

	public function __construct( private RequestService $requests ) {}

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
		$user    = get_user_by( 'id', get_current_user_id() );
		$type    = sanitize_key( (string) $request->get_param( 'type' ) );
		$details = sanitize_textarea_field( (string) $request->get_param( 'details' ) );
		if ( ! $user ) {
			return $this->respond( false, __( 'User not found.', 'blazing-sun' ), 404 );
		}
		if ( ! in_array( $type, RequestService::USER_TYPES, true ) || '' === trim( $details ) ) {
			return $this->respond( false, __( 'Choose a request type and describe your request.', 'blazing-sun' ), 400 );
		}
		if ( $this->is_rate_limited_by_key( 'bs_gdpr_user_request_', (string) $user->ID, self::MAX_ATTEMPTS ) ) {
			return $this->respond( false, __( 'Too many attempts. Please try again later.', 'blazing-sun' ), 429 );
		}
		$this->increment_rate_limit( 'bs_gdpr_user_request_', (string) $user->ID, self::WINDOW_SEC );

		$name    = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
		$created = $this->requests->create_for_user( (int) $user->ID, (string) $user->user_email, $name, $type, $details );
		if ( null === $created ) {
			return $this->respond( false, __( 'Something went wrong. Please try again.', 'blazing-sun' ), 500 );
		}

		/* translators: %s: request reference */
		return $this->respond( true, sprintf( __( 'Your request was received. Reference: %s', 'blazing-sun' ), $created['uuid'] ), 200 );
	}

	private function respond( bool $success, string $message, int $status ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => $success,
				'message' => $message,
			),
			$status
		);
	}
}
