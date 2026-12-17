<?php
/**
 * REST Profile Delete Endpoint
 *
 * Lets the signed-in user delete their own account and everything stored
 * about them (GDPR right to erasure). Needs the current password and the
 * confirmation checkbox; sends a confirmation email afterwards.
 * POST /wp-json/blazing-sun-auth/v1/profile/delete
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\GdprMailer;
use BlazingSun\Gdpr\PersonalData;
use BlazingSun\RestApi\RateLimiter;
use BlazingSun\RestApi\RestLogger;

class ProfileDelete {

	use RateLimiter;
	use RestLogger;

	const REST_NAMESPACE = 'blazing-sun-auth/v1';
	const ROUTE          = '/profile/delete';
	const MAX_ATTEMPTS   = 5;
	const WINDOW_SEC     = 900;

	private GdprMailer $mailer;

	public function __construct( private PersonalData $personal_data, ?GdprMailer $mailer = null ) {
		$this->mailer = $mailer ?? new GdprMailer();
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
				'permission_callback' => 'bs_jwt_or_cookie_permission_check',
				'args'                => array(
					'password' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * Handle the account deletion request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$user    = get_user_by( 'id', $user_id );

		if ( ! $user ) {
			return $this->respond( false, __( 'User not found.', 'blazing-sun' ), 404 );
		}
		if ( true !== rest_sanitize_boolean( $request->get_param( 'confirm' ) ) ) {
			return $this->respond( false, __( 'Please confirm that your account and data will be permanently deleted.', 'blazing-sun' ), 400 );
		}
		if ( $this->is_rate_limited_by_key( 'bs_delete_attempts_', (string) $user_id, self::MAX_ATTEMPTS ) ) {
			return $this->respond( false, __( 'Too many attempts. Please try again later.', 'blazing-sun' ), 429 );
		}
		if ( ! wp_check_password( (string) $request->get_param( 'password' ), $user->user_pass, $user_id ) ) {
			$this->increment_rate_limit( 'bs_delete_attempts_', (string) $user_id, self::WINDOW_SEC );
			$this->log( 'Account delete refused: wrong password, user_id=' . $user_id );
			return $this->respond( false, __( 'Password is incorrect.', 'blazing-sun' ), 400 );
		}
		// Deleting a user deletes their posts and pages; staff accounts are removed by an administrator instead.
		if ( user_can( $user_id, 'edit_posts' ) ) {
			return $this->respond( false, __( 'This account manages site content. Please ask an administrator to remove it.', 'blazing-sun' ), 403 );
		}

		if ( ! $this->personal_data->erase_all( (string) $user->user_email ) ) {
			$this->log( 'Account delete: some personal data was retained by an eraser, user_id=' . $user_id );
		}

		wp_logout();
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		if ( ! wp_delete_user( $user_id ) ) {
			$this->log( 'Server error: wp_delete_user failed, user_id=' . $user_id );
			return $this->respond( false, __( 'Your account could not be deleted. Please contact us.', 'blazing-sun' ), 500 );
		}

		$this->mailer->account_deleted( (string) $user->user_email );

		return $this->respond( true, __( 'Your account and data have been deleted.', 'blazing-sun' ), 200 );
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
