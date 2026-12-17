<?php
/**
 * REST Cookie Consent Endpoint
 *
 * Records a visitor's cookie choices as proof of consent (Art. 7(1)) and
 * issues the consent id with its signature for the consent cookie.
 * POST /wp-json/blazing-sun/v1/gdpr/consent
 * Body: {action, services[], consent_version, banner_hash, page, locale}
 * Answer: {consent_id, issued_at, signature, consent_version, keys, services, categories}
 *
 * Open to anonymous visitors and sent without a nonce, because the banner
 * is also shown on statically cached pages. It only ever appends a log row;
 * rate limited per IP, body limited to 4 KB.
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\Policies;
use BlazingSun\RestApi\RateLimiter;

class GdprConsent {

	use RateLimiter;

	const REST_NAMESPACE = 'blazing-sun/v1';
	const ROUTE          = '/gdpr/consent';
	const MAX_ATTEMPTS   = 10;
	const WINDOW_SEC     = 60;
	const MAX_BODY_BYTES = 4096;

	private ConsentLog $consents;
	private Policies $policies;

	public function __construct( ?ConsentLog $consents = null, ?Policies $policies = null ) {
		$this->consents = $consents ?? new ConsentLog();
		$this->policies = $policies ?? new Policies();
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
					'action'   => array(
						'type'    => 'string',
						'default' => 'save',
					),
					'services' => array(
						'type'    => 'array',
						'default' => array(),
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
		$ip = $this->get_client_ip();

		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY_BYTES ) {
			return $this->respond( array(), 413 );
		}
		$action = (string) $request->get_param( 'action' );
		if ( ! in_array( $action, ConsentLog::ACTIONS, true ) ) {
			return $this->respond( array(), 400 );
		}
		if ( $this->is_rate_limited_by_ip( 'bs_gdpr_consent_', $this->ip_limit_key( $ip ), self::MAX_ATTEMPTS ) ) {
			return $this->respond( array(), 429 );
		}
		$this->increment_rate_limit( 'bs_gdpr_consent_', $this->ip_limit_key( $ip ), self::WINDOW_SEC );

		// "keys" is what the script sent before consent ids were issued by the server.
		$submitted = $request->get_param( 'services' );
		$submitted = is_array( $submitted ) && array() !== $submitted ? $submitted : $request->get_param( 'keys' );
		$resolved  = GdprSettings::resolve( 'gpc' === $action || 'reject_all' === $action || ! is_array( $submitted ) ? array() : $submitted );
		$version   = GdprSettings::get()['version'];
		$id        = wp_generate_uuid4();
		$issued_at = time();
		$hash      = (string) $request->get_param( 'banner_hash' );
		$page      = (string) wp_parse_url( (string) $request->get_param( 'page' ), PHP_URL_PATH );
		$locale    = (string) $request->get_param( 'locale' );
		$policy    = $this->policies->current_version( 'privacy' );
		try {
			// Signed before the proof is stored: no row for a consent the browser cannot hold.
			$signature = GdprSettings::sign( $id, $version, $issued_at, $resolved['keys'] );
		} catch ( \RuntimeException $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the owner must fix the salt; no personal data.
			error_log( $error->getMessage() );
			return $this->respond( array(), 500 );
		}

		$recorded = $this->consents->record(
			array(
				'consent_id'     => $id,
				'user_id'        => get_current_user_id(),
				'action'         => $action,
				'services'       => $resolved['services'],
				'categories'     => $resolved['categories'],
				'version'        => $version,
				'policy_version' => $policy > 0 ? $policy : null,
				'banner_hash'    => 1 === preg_match( '/^[0-9a-f]{64}$/', $hash ) ? $hash : '',
				'locale'         => 1 === preg_match( '/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/', $locale ) ? substr( $locale, 0, 20 ) : '',
				'page'           => substr( sanitize_text_field( $page ), 0, 255 ),
				'ip'             => $ip,
				// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__HTTP_USER_AGENT__ -- stored as proof of consent; this endpoint is never cached.
				'user_agent'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			)
		);
		if ( ! $recorded ) {
			return $this->respond( array(), 500 );
		}

		return $this->respond(
			array(
				'consent_id'      => $id,
				'issued_at'       => $issued_at,
				'signature'       => $signature,
				'consent_version' => $version,
				'keys'            => $resolved['keys'],
				'services'        => $resolved['services'],
				'categories'      => $resolved['categories'],
			),
			200
		);
	}

	/**
	 * @param array<string,mixed> $data Answer fields.
	 */
	private function respond( array $data, int $status ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'success' => 200 === $status ) + $data, $status );
	}
}
