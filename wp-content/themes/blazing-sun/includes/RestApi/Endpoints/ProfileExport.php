<?php
/**
 * REST Profile Export Endpoint
 *
 * The signed-in user's data as a ZIP (data.json + data.html), base64 in the
 * JSON answer so it works with cookie and token sign-in alike (Art. 15, 20).
 * GET /wp-json/blazing-sun-auth/v1/profile/export
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\ExportArchive;
use BlazingSun\Gdpr\PersonalData;

class ProfileExport {

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/export';

	public function __construct( private PersonalData $personal_data ) {}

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
		$user = get_user_by( 'id', get_current_user_id() );
		if ( ! $user ) {
			return new \WP_REST_Response( array( 'success' => false ), 404 );
		}
		$email    = (string) $user->user_email;
		$document = ExportArchive::document( (int) $user->ID, $email, $this->personal_data->export_all( $email ) );
		try {
			$zip = ExportArchive::zip( $document );
		} catch ( \RuntimeException $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed export must leave a trace; the user id only.
			error_log( 'Blazing Sun GDPR: export for user ' . (int) $user->ID . ' failed: ' . $error->getMessage() );
			return new \WP_REST_Response( array( 'success' => false ), 500 );
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'filename' => 'my-data-' . gmdate( 'Y-m-d' ) . '.zip',
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ZIP inside a JSON answer.
					'zip'      => base64_encode( $zip ),
				),
			),
			200
		);
	}
}
