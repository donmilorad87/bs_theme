<?php
/**
 * EmailJwtAjaxController — save handlers for Email Config + JWT Auth admin tabs.
 *
 * Separated from ThemeSettings god class. Both handlers share the same
 * "decode → validate → sanitize → persist" pattern but touch different
 * options.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Services\JwtService;
use BlazingSun\Seo\Admin\AjaxRequestParser;

final class EmailJwtAjaxController {

	private const VALID_ENCRYPTIONS = array( 'tls', 'ssl', 'none' );
	private const MIN_PORT          = 1;
	private const MAX_PORT          = 65535;
	private const MIN_JWT_HOURS     = 1;
	private const MAX_JWT_HOURS     = 8760;

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function save_email_config(): void {
		$this->parser->verify( 'bs_admin_save_email_config_nonce' );

		$decoded = $this->decode_raw_input();
		if ( null === $decoded ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email config JSON.', 'blazing-sun' ) ) );
			return;
		}

		if ( array_key_exists( 'template_enabled', $decoded ) ) {
			update_option( 'bs_email_template_enabled', (bool) $decoded['template_enabled'] ? 'on' : 'off' );
		}
		if ( array_key_exists( 'email_enabled', $decoded ) ) {
			update_option( 'bs_email_enabled', (bool) $decoded['email_enabled'] ? 'on' : 'off' );
		}

		$encryption = isset( $decoded['encryption'] ) ? sanitize_text_field( (string) $decoded['encryption'] ) : 'tls';
		if ( ! in_array( $encryption, self::VALID_ENCRYPTIONS, true ) ) {
			$encryption = 'tls';
		}

		$port = isset( $decoded['port'] ) ? (int) $decoded['port'] : 587;
		if ( $port < self::MIN_PORT || $port > self::MAX_PORT ) {
			$port = 587;
		}

		$existing = json_decode( (string) get_option( 'bs_email_config', '{}' ), true );
		$existing = is_array( $existing ) ? $existing : array();
		$new_pass = isset( $decoded['password'] ) ? sanitize_text_field( (string) $decoded['password'] ) : '';
		$password = '' !== $new_pass ? $new_pass : (string) ( $existing['password'] ?? '' );

		update_option(
			'bs_email_config',
			wp_json_encode(
				array(
					'host'       => isset( $decoded['host'] ) ? sanitize_text_field( (string) $decoded['host'] ) : '',
					'port'       => $port,
					'username'   => isset( $decoded['username'] ) ? sanitize_text_field( (string) $decoded['username'] ) : '',
					'password'   => $password,
					'encryption' => $encryption,
					'from_email' => isset( $decoded['from_email'] ) ? sanitize_email( (string) $decoded['from_email'] ) : '',
					'from_name'  => isset( $decoded['from_name'] ) ? sanitize_text_field( (string) $decoded['from_name'] ) : '',
				),
			),
		);

		wp_send_json_success( array( 'message' => __( 'Email configuration saved.', 'blazing-sun' ) ) );
	}

	public function save_jwt_auth(): void {
		$this->parser->verify( 'bs_admin_save_jwt_auth_nonce' );

		$user_management_enabled = bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) );
		if ( ! $user_management_enabled ) {
			wp_send_json_error( array( 'message' => __( 'JWT auth is disabled because login/registration is turned off.', 'blazing-sun' ) ) );
			return;
		}

		$decoded = $this->decode_raw_input();
		if ( null === $decoded ) {
			wp_send_json_error( array( 'message' => __( 'Invalid JWT auth JSON.', 'blazing-sun' ) ) );
			return;
		}

		$expiration_hours = max(
			self::MIN_JWT_HOURS,
			min( self::MAX_JWT_HOURS, isset( $decoded['expiration_hours'] ) ? (int) $decoded['expiration_hours'] : 24 ),
		);

		$jwt_enabled = ! array_key_exists( 'enabled', $decoded ) || (bool) $decoded['enabled'];
		$secret      = isset( $decoded['secret'] ) ? sanitize_text_field( (string) $decoded['secret'] ) : '';

		/* A shorter secret would be saved but then silently refused by JwtService, leaving logins without a token. */
		if ( '' !== $secret && strlen( $secret ) < JwtService::MIN_SECRET_LEN ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: minimum number of characters */
						__( 'The JWT secret must be at least %d characters. Use the Generate button.', 'blazing-sun' ),
						JwtService::MIN_SECRET_LEN
					),
				)
			);
			return;
		}

		update_option(
			'bs_jwt_auth',
			wp_json_encode(
				array(
					'enabled'          => $jwt_enabled,
					'secret'           => $secret,
					'expiration_hours' => $expiration_hours,
				),
			),
		);

		wp_send_json_success( array( 'message' => __( 'JWT auth settings saved.', 'blazing-sun' ) ) );
	}

	/**
	 * These handlers accept the raw `input` as a JSON string (not the
	 * `input` field shape the SEO parser expects), so we parse $_POST
	 * directly here. The nonce is validated by parser->verify() above.
	 *
	 * @return array<string, mixed>|null Decoded payload or null on invalid JSON.
	 */
	private function decode_raw_input(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() already checked nonce; JSON is decoded + sanitized field-by-field.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '';
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}
}
