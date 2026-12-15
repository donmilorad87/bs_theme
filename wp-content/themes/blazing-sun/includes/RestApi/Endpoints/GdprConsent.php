<?php
/**
 * REST Cookie Consent Endpoint
 *
 * Records a visitor's cookie choices as proof of consent.
 * POST /wp-json/blazing-sun/v1/gdpr/consent
 *
 * Open to anonymous visitors and sent without a nonce, because the banner
 * is also shown on statically cached pages. It only ever appends a log row.
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\RestApi\RateLimiter;

class GdprConsent {

	use RateLimiter;

	const REST_NAMESPACE = 'blazing-sun/v1';
	const ROUTE          = '/gdpr/consent';
	const MAX_ATTEMPTS   = 10;
	const WINDOW_SEC     = 60;

	private ConsentLog $consents;

	public function __construct( ?ConsentLog $consents = null ) {
		$this->consents = $consents ?? new ConsentLog();
	}

	/**
	 * Register the route.
	 */
	public function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( GdprSettings::class, 'enabled' ),
				'args'                => array(
					'consent_id' => array(
						'required' => true,
						'type'     => 'string',
					),
					'keys'       => array(
						'required' => false,
						'type'     => 'array',
						'default'  => array(),
					),
				),
			)
		);
	}

	/**
	 * Handle the consent record request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$consent_id = (string) $request->get_param( 'consent_id' );
		$keys       = $request->get_param( 'keys' );
		$ip         = $this->get_client_ip();

		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $consent_id ) ) {
			return $this->respond( false, 400 );
		}
		if ( $this->is_rate_limited_by_ip( 'bs_gdpr_consent_', $ip, self::MAX_ATTEMPTS ) ) {
			return $this->respond( false, 429 );
		}
		$this->increment_rate_limit( 'bs_gdpr_consent_', $ip, self::WINDOW_SEC );

		$submitted = array_map( 'sanitize_key', array_filter( array_slice( is_array( $keys ) ? $keys : array(), 0, GdprSettings::MAX_KEYS ), 'is_string' ) );
		$allowed   = array_values( array_intersect( GdprSettings::consent_keys(), $submitted ) );
		$settings  = GdprSettings::get();

		$this->consents->prune( $settings['retention_months'] );
		$recorded = $this->consents->record( $consent_id, get_current_user_id(), $allowed, $settings['version'], $ip );

		return $this->respond( $recorded, $recorded ? 200 : 500 );
	}

	private function respond( bool $success, int $status ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'success' => $success ), $status );
	}
}
