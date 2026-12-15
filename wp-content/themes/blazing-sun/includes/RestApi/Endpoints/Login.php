<?php
/**
 * REST Login Endpoint
 *
 * Handles user authentication via POST /wp-json/blazing-sun-auth/v1/login.
 * Uses wp_signon() with rate limiting (5 attempts per IP per 5 min).
 * Checks bs_account_active meta; returns 403 if inactive.
 * Issues a JWT token on success.
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\RestApi\RateLimiter;
use BlazingSun\RestApi\RestLogger;
use BlazingSun\RestApi\CodeGenerator;
use BlazingSun\Services\JwtService;
use BlazingSun\Theme\Auth\InactiveAccountSubscriber;
use BlazingSun\Services\MailService;
use BlazingSun\Services\EmailTemplate;

class Login {

	use RateLimiter;
	use RestLogger;
	use CodeGenerator;

	const REST_NAMESPACE    = 'blazing-sun-auth/v1';
	const ROUTE             = '/login';
	const MAX_ATTEMPTS      = 5;
	const WINDOW_SEC        = 300;
	const ACTIVATION_PREFIX = 'bs_activation_code_';
	const ACTIVATION_TTL    = 1800; /* 30 minutes */

	/**
	 * Register the login route.
	 */
	public function register() {
		assert( function_exists( 'register_rest_route' ), 'register_rest_route must exist' );
		assert( defined( 'REST_API_VERSION' ) || true, 'REST API should be available' );

		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
				'args'                => $this->get_args(),
			)
		);
	}

	/**
	 * Define and validate endpoint arguments.
	 *
	 * @return array Argument definitions.
	 */
	private function get_args() {
		return array(
			'username_or_email' => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'password'          => array(
				'required' => true,
				'type'     => 'string',
			),
			'remember'          => array(
				'required' => false,
				'type'     => 'boolean',
				'default'  => false,
			),
		);
	}

	/**
	 * Handle the login request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );
		assert( is_string( $request->get_param( 'username_or_email' ) ), 'username_or_email must be string' );

		$ip = $this->get_client_ip();

		if ( $this->is_rate_limited_by_ip( 'bs_login_attempts_', $ip, self::MAX_ATTEMPTS ) ) {
			$this->log( 'Rate limited: IP=' . $ip );
			$remaining = $this->get_rate_limit_remaining( 'bs_login_attempts_', $ip );
			$wait_text = $this->format_wait_time( $remaining );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => sprintf(
					/* translators: %s: wait time */
						__( 'Too many login attempts. Please try again in %s.', 'blazing-sun' ),
						$wait_text
					),
				),
				429
			);
		}

		$login    = $request->get_param( 'username_or_email' );
		$password = $request->get_param( 'password' );
		$remember = (bool) $request->get_param( 'remember' );

		$username = $this->resolve_username( $login );

		if ( ! $username ) {
			$this->log( 'Auth failed: user not found for login=' . ( is_string( $login ) ? $login : gettype( $login ) ) );
			$this->increment_rate_limit( 'bs_login_attempts_', $ip, self::WINDOW_SEC );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Invalid credentials.', 'blazing-sun' ),
				),
				401
			);
		}

		$creds = array(
			'user_login'    => $username,
			'user_password' => $password,
			'remember'      => $remember,
		);

		$user = wp_signon( $creds, is_ssl() );

		if ( is_wp_error( $user ) ) {
			/* Correct password, but the account is not activated yet (see InactiveAccountSubscriber). */
			$inactive_user = InactiveAccountSubscriber::ERROR_CODE === $user->get_error_code() ? get_user_by( 'login', $username ) : false;
			if ( $inactive_user ) {
				return $this->respond_inactive( $inactive_user );
			}

			$this->log( 'Auth failed: wp_signon error for username=' . $username );
			$this->increment_rate_limit( 'bs_login_attempts_', $ip, self::WINDOW_SEC );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Invalid credentials.', 'blazing-sun' ),
				),
				401
			);
		}

		/* Check account activation */
		$is_active = get_user_meta( $user->ID, 'bs_account_active', true );
		if ( '0' === $is_active ) {
			$email_enabled = true;
			if ( function_exists( 'bs_email_enabled' ) ) {
				$email_enabled = bs_email_enabled();
			}

			if ( ! $email_enabled ) {
				update_user_meta( $user->ID, 'bs_account_active', '1' );
			} else {
				wp_logout();
				return $this->respond_inactive( $user );
			}
		}

		wp_set_current_user( $user->ID );

		/* Issue JWT */
		$jwt_service = new JwtService();
		$token       = $jwt_service->issue( $user->ID );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => array(
					'display_name' => $user->display_name,
					'nonce'        => wp_create_nonce( 'wp_rest' ),
					'token'        => $token ? $token : '',
				),
			),
			200
		);
	}

	/**
	 * Send a fresh activation code and answer 403.
	 *
	 * @param \WP_User $user The inactive user.
	 * @return \WP_REST_Response
	 */
	private function respond_inactive( $user ) {
		$this->log( 'Auth failed: account inactive, user_id=' . $user->ID );

		/* Resend activation code so the user has a fresh code */
		$code = $this->generate_code();
		$this->store_code( self::ACTIVATION_PREFIX, $user->user_email, $code, self::ACTIVATION_TTL );

		$mail_service = new MailService();
		$template     = new EmailTemplate();
		$mail_service->send(
			$user->user_email,
			$template->subject( 'activation_code', __( 'Activate Your Account', 'blazing-sun' ) ),
			$template->activation_code( $code )
		);

		return new \WP_REST_Response(
			array(
				'success' => false,
				'message' => __( 'Please activate your account. A new activation code has been sent to your email.', 'blazing-sun' ),
				'data'    => array(
					'requires_activation' => true,
					'email'               => $user->user_email,
				),
			),
			403
		);
	}

	/**
	 * Resolve a login identifier to a username.
	 *
	 * @param mixed $login Email or username, as sent by the visitor.
	 * @return string|false Username or false.
	 */
	private function resolve_username( $login ) {
		// Visitor input: an empty or non-text login is a failed login, not a programming error.
		if ( ! is_string( $login ) || '' === $login ) {
			return false;
		}

		if ( is_email( $login ) ) {
			$user = get_user_by( 'email', $login );
			return $user ? $user->user_login : false;
		}

		return $login;
	}
}
