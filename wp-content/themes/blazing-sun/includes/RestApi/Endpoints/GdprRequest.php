<?php
/**
 * REST Privacy Request Endpoint (guests)
 *
 * Anyone can send a data-subject request; it is kept "unverified" until
 * the address is confirmed through the emailed link (spec §5). The answer
 * is the same whether or not the address is known, and is rate limited
 * per IP and per address.
 * POST /wp-json/blazing-sun/v1/gdpr/request
 *
 * No nonce: the form may sit on a statically cached page, and the email
 * confirmation is what proves the request came from the address owner.
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\RequestService;
use BlazingSun\RestApi\RateLimiter;

class GdprRequest {

	use RateLimiter;

	const REST_NAMESPACE = 'blazing-sun/v1';
	const ROUTE          = '/gdpr/request';
	const MAX_ATTEMPTS   = 3;
	const WINDOW_SEC     = 3600;
	const MAX_BODY_BYTES = 12000;

	public function __construct( private RequestService $requests ) {}

	public function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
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
		$type    = sanitize_key( (string) $request->get_param( 'type' ) );
		$email   = sanitize_email( (string) $request->get_param( 'email' ) );
		$name    = substr( sanitize_text_field( (string) $request->get_param( 'name' ) ), 0, 190 );
		$details = sanitize_textarea_field( (string) $request->get_param( 'details' ) );
		$ip      = $this->get_client_ip();

		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY_BYTES ) {
			return $this->respond( false, __( 'Your message is too long.', 'blazing-sun' ), 413 );
		}
		if ( ! in_array( $type, RequestService::TYPES, true ) || ! is_email( $email ) ) {
			return $this->respond( false, __( 'Choose a request type and enter a valid email address.', 'blazing-sun' ), 400 );
		}
		$email_key = md5( strtolower( $email ) );
		if ( $this->is_rate_limited_by_ip( 'bs_gdpr_request_', $this->ip_limit_key( $ip ), self::MAX_ATTEMPTS ) || $this->is_rate_limited_by_key( 'bs_gdpr_request_mail_', $email_key, self::MAX_ATTEMPTS ) ) {
			return $this->respond( false, __( 'Too many requests. Please try again later.', 'blazing-sun' ), 429 );
		}
		$this->increment_rate_limit( 'bs_gdpr_request_', $this->ip_limit_key( $ip ), self::WINDOW_SEC );
		$this->increment_rate_limit( 'bs_gdpr_request_mail_', $email_key, self::WINDOW_SEC );

		$created = $this->requests->create_guest( $type, $email, $name, $details, rest_url( self::REST_NAMESPACE . GdprRequestVerify::ROUTE ) );
		if ( null === $created ) {
			return $this->respond( false, __( 'Something went wrong. Please try again.', 'blazing-sun' ), 500 );
		}

		return $this->respond( true, __( 'Thank you. We have sent you an email: open the link in it within 48 hours to confirm your request.', 'blazing-sun' ), 200 );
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
