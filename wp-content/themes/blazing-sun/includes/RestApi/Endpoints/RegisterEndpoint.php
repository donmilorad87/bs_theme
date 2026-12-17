<?php
/**
 * REST Register Endpoint
 *
 * Handles user registration via POST /wp-json/blazing-sun-auth/v1/register.
 * Creates a subscriber account with bs_account_active = 0,
 * generates a 6-digit activation code, and sends it via email.
 * Rate limited: 3 registrations per IP per hour.
 * In GDPR mode the terms / privacy acceptance and the minimum-age
 * confirmation are required and stored as acceptances (spec §8); the
 * optional marketing opt-in is stored with its time.
 *
 * @package BlazingSun\RestApi\Endpoints
 */

namespace BlazingSun\RestApi\Endpoints;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\Policies;
use BlazingSun\Gdpr\ProfileDetails;
use BlazingSun\RestApi\RateLimiter;
use BlazingSun\RestApi\RestLogger;
use BlazingSun\RestApi\CodeGenerator;
use BlazingSun\RestApi\PasswordValidator;
use BlazingSun\Services\MailService;
use BlazingSun\Services\EmailTemplate;

class RegisterEndpoint {

	use RateLimiter;
	use RestLogger;
	use CodeGenerator;
	use PasswordValidator;

	const REST_NAMESPACE       = 'blazing-sun-auth/v1';
	const ROUTE                = '/register';
	const MAX_ATTEMPTS         = 3;
	const WINDOW_SEC           = 3600;
	const MIN_USERNAME         = 4;
	const MAX_USERNAME_SPECIAL = 2;
	const ACTIVATION_PREFIX    = 'bs_activation_code_';
	const ACTIVATION_TTL       = 1800; /* 30 minutes */

	private Policies $policies;

	public function __construct( ?Policies $policies = null ) {
		$this->policies = $policies ?? new Policies();
	}

	/**
	 * Register the REST route for user registration.
	 */
	public function register(): void {
		assert( function_exists( 'register_rest_route' ), 'register_rest_route must exist' );
		assert( function_exists( 'wp_insert_user' ), 'wp_insert_user must exist' );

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
	 * Define endpoint arguments.
	 *
	 * @return array Argument definitions.
	 */
	private function get_args() {
		return array(
			'username'         => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_user',
			),
			'email'            => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
			),
			'password'         => array(
				'required' => true,
				'type'     => 'string',
			),
			'password_confirm' => array(
				'required' => true,
				'type'     => 'string',
			),
			'first_name'       => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'last_name'        => array(
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
	}

	/**
	 * Handle the registration request.
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return \WP_REST_Response
	 */
	public function handle( \WP_REST_Request $request ) {
		assert( $request instanceof \WP_REST_Request, 'Request must be WP_REST_Request' );
		assert( is_string( $request->get_param( 'username' ) ), 'username must be string' );

		$ip = $this->get_client_ip();

		if ( $this->is_rate_limited_by_ip( 'bs_register_attempts_', $ip, self::MAX_ATTEMPTS ) ) {
			$this->log( 'Rate limited: IP=' . $ip );
			$remaining = $this->get_rate_limit_remaining( 'bs_register_attempts_', $ip );
			$wait_text = $this->format_wait_time( $remaining );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => sprintf(
					/* translators: %s: wait time */
						__( 'Too many registration attempts. Please try again in %s.', 'blazing-sun' ),
						$wait_text
					),
				),
				429
			);
		}

		$username         = $request->get_param( 'username' );
		$email            = $request->get_param( 'email' );
		$password         = $request->get_param( 'password' );
		$password_confirm = $request->get_param( 'password_confirm' );
		$first_name       = $request->get_param( 'first_name' );
		$last_name        = $request->get_param( 'last_name' );

		$validation = $this->validate( $username, $email, $password, $password_confirm, $first_name, $last_name );
		if ( ! is_wp_error( $validation ) && GdprSettings::enabled() ) {
			$validation = $this->validate_gdpr( $request );
		}

		if ( is_wp_error( $validation ) ) {
			if ( in_array( $validation->get_error_code(), array( 'username_taken', 'email_taken' ), true ) ) {
				$this->increment_rate_limit( 'bs_register_attempts_', $ip, self::WINDOW_SEC );
			}
			$this->log( 'Validation failed: ' . $validation->get_error_message() );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => $validation->get_error_message(),
				),
				400
			);
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => $username,
				'user_email' => $email,
				'user_pass'  => $password,
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'role'       => 'subscriber',
			)
		);

		if ( is_wp_error( $user_id ) ) {
			$this->log( 'Server error: wp_insert_user failed, username=' . $username );
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => __( 'Registration failed. Please try again.', 'blazing-sun' ),
				),
				500
			);
		}

		$this->increment_rate_limit( 'bs_register_attempts_', $ip, self::WINDOW_SEC );

		if ( GdprSettings::enabled() ) {
			// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__HTTP_USER_AGENT__ -- stored as proof of acceptance; REST answers are not cached.
			$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$this->policies->accept_current( (int) $user_id, $ip, $agent );
			ProfileDetails::set_marketing( (int) $user_id, (bool) rest_sanitize_boolean( $request->get_param( 'marketing_opt_in' ) ) );
		}

		$email_enabled = true;
		if ( function_exists( 'bs_email_enabled' ) ) {
			$email_enabled = bs_email_enabled();
		}

		if ( ! $email_enabled ) {
			update_user_meta( $user_id, 'bs_account_active', '1' );

			return new \WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'Account created! You can now log in.', 'blazing-sun' ),
					'data'    => array(
						'email' => $email,
					),
				),
				200
			);
		}

		/* Mark account as inactive */
		update_user_meta( $user_id, 'bs_account_active', '0' );

		/* Generate and store activation code */
		$code = $this->generate_code();
		$this->store_code( self::ACTIVATION_PREFIX, $email, $code, self::ACTIVATION_TTL );

		/* Send activation email */
		$mail_service = new MailService();
		$template     = new EmailTemplate();
		$mail_service->send( $email, $template->subject( 'activation_code', __( 'Activate Your Account', 'blazing-sun' ) ), $template->activation_code( $code ) );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Account created! Please check your email for the activation code.', 'blazing-sun' ),
				'data'    => array(
					'email' => $email,
				),
			),
			200
		);
	}

	/**
	 * Validate registration inputs.
	 *
	 * @param string $username         Username.
	 * @param string $email            Email.
	 * @param string $password         Password.
	 * @param string $password_confirm Confirmation.
	 * @param string $first_name       First name.
	 * @param string $last_name        Last name.
	 * @return true|\WP_Error
	 */
	/**
	 * GDPR mode: terms and privacy accepted, minimum age confirmed (server-side, not only in the form).
	 *
	 * @param \WP_REST_Request $request The request object.
	 * @return true|\WP_Error
	 */
	private function validate_gdpr( \WP_REST_Request $request ) {
		if ( true !== rest_sanitize_boolean( $request->get_param( 'accept_terms' ) ) ) {
			return new \WP_Error( 'terms_required', __( 'You must accept the Terms and Conditions and the Privacy Policy.', 'blazing-sun' ) );
		}
		if ( true !== rest_sanitize_boolean( $request->get_param( 'confirm_age' ) ) ) {
			/* translators: %d: minimum age in years */
			return new \WP_Error( 'age_required', sprintf( __( 'You must confirm that you are at least %d years old.', 'blazing-sun' ), GdprSettings::get()['minimum_age'] ) );
		}

		return true;
	}

	private function validate( $username, $email, $password, $password_confirm, $first_name, $last_name ) {
		assert( is_string( $username ), 'Username must be a string' );
		assert( is_string( $email ), 'Email must be a string' );

		/* First name required */
		if ( empty( trim( $first_name ) ) ) {
			return new \WP_Error( 'invalid_first_name', __( 'First name is required.', 'blazing-sun' ) );
		}

		/* Last name required */
		if ( empty( trim( $last_name ) ) ) {
			return new \WP_Error( 'invalid_last_name', __( 'Last name is required.', 'blazing-sun' ) );
		}

		/* Username min length */
		if ( strlen( $username ) < self::MIN_USERNAME ) {
			return new \WP_Error( 'invalid_username', __( 'Username must be at least 4 characters.', 'blazing-sun' ) );
		}

		/* Username allowed characters: alphanumeric, hyphen, underscore, dot */
		if ( ! preg_match( '/^[a-zA-Z0-9._-]+$/', $username ) ) {
			return new \WP_Error( 'invalid_username', __( 'Username may only contain letters, numbers, hyphens, underscores, and dots.', 'blazing-sun' ) );
		}

		/* Username max 2 special characters (-, _, .) */
		$special_count = preg_match_all( '/[._-]/', $username );
		if ( $special_count > self::MAX_USERNAME_SPECIAL ) {
			return new \WP_Error( 'invalid_username', __( 'Username may contain at most 2 special characters (-, _, .).', 'blazing-sun' ) );
		}

		/* Email valid format */
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'invalid_email', __( 'Please enter a valid email address.', 'blazing-sun' ) );
		}

		/* Password strength (min 8, lowercase, uppercase, digit, special) */
		$pw_check = $this->validate_password_strength( $password );
		if ( is_wp_error( $pw_check ) ) {
			return $pw_check;
		}

		if ( $password !== $password_confirm ) {
			return new \WP_Error( 'password_mismatch', __( 'Passwords do not match.', 'blazing-sun' ) );
		}

		if ( username_exists( $username ) ) {
			return new \WP_Error( 'username_taken', __( 'That username is already taken.', 'blazing-sun' ) );
		}

		if ( email_exists( $email ) ) {
			return new \WP_Error( 'email_taken', __( 'That email is already registered.', 'blazing-sun' ) );
		}

		return true;
	}
}
