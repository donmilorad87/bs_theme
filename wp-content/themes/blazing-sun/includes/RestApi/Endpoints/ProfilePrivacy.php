<?php
/**
 * REST Profile Privacy Endpoint
 *
 * The signed-in user's privacy overview for the profile page (spec §4):
 * profile details, consent history, accepted policies, own requests and
 * the policies still to accept.
 * GET /wp-json/blazing-sun-auth/v1/profile/privacy
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprMailer;
use BlazingSun\Gdpr\Policies;
use BlazingSun\Gdpr\ProfileDetails;
use BlazingSun\Gdpr\RequestService;
use BlazingSun\Gdpr\RequestStore;

class ProfilePrivacy {

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/privacy';
	const MAX_ROWS       = 100;

	public function __construct(
		private ConsentLog $consents,
		private Policies $policies,
		private RequestStore $requests,
	) {}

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
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );
		$user_id = get_current_user_id();

		$consents = array();
		foreach ( array_slice( $this->consents->for_user( $user_id ), 0, self::MAX_ROWS ) as $row ) {
			$consents[] = array(
				'date'       => (string) $row['created_at'],
				'consent_id' => (string) $row['consent_id'],
				'action'     => (string) ( $row['action'] ?? '' ),
				'allowed'    => trim( ( $row['categories'] ?? '' ) . ',' . ( $row['choices'] ?? '' ), ',' ),
				'version'    => (int) $row['version'],
			);
		}
		$acceptances = array();
		foreach ( array_slice( $this->policies->acceptances( $user_id ), 0, self::MAX_ROWS ) as $row ) {
			$acceptances[] = array(
				'document' => (string) $row['document'],
				'version'  => (int) $row['version'],
				'date'     => (string) $row['accepted_at'],
			);
		}
		$requests = array();
		foreach ( $this->requests->list( array( 'user_id' => $user_id ), self::MAX_ROWS ) as $row ) {
			$requests[] = array(
				'reference' => (string) $row['uuid'],
				'type'      => GdprMailer::type_label( (string) $row['type'] ),
				'status'    => (string) $row['status'],
				'created'   => (string) $row['created_at'],
				'due'       => (string) RequestService::deadline( $row ),
				'response'  => (string) ( $row['response'] ?? '' ),
			);
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'details'     => ProfileDetails::get( $user_id ),
					'consents'    => $consents,
					'acceptances' => $acceptances,
					'requests'    => $requests,
					'missing'     => $this->policies->missing( $user_id ),
				),
			),
			200
		);
	}
}
