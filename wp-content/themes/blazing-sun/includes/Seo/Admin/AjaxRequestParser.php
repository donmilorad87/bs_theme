<?php
/**
 * AjaxRequestParser — shared request plumbing for SEO admin AJAX handlers.
 *
 * Verifies nonce + capability, decodes the `input` JSON payload, and
 * pulls sanitized string fields out of it. Extracted from the original
 * SeoSettings god class so every AJAX controller shares one verified
 * implementation.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

final class AjaxRequestParser {

	private const NONCE_ACTION     = 'bs_seo_nonce';
	private const NONCE_FIELD      = 'nonce';
	private const MAX_FIELD_LENGTH = 5000;

	/**
	 * Check nonce + `manage_options` capability. Emits wp_send_json_error
	 * and dies on failure (matching the WP AJAX contract).
	 *
	 * @param string $nonce_action Override the default (SEO) nonce action.
	 *                             Theme admin controllers pass their own
	 *                             per-action nonce name here.
	 */
	public function verify( string $nonce_action = self::NONCE_ACTION ): void {
		check_ajax_referer( $nonce_action, self::NONCE_FIELD );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'blazing-sun' ) ) );
		}
	}

	/**
	 * Decode the JSON payload posted in the `input` field.
	 *
	 * @return array<string, mixed>
	 */
	public function parse_input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce is checked via verify() at every call site.
		if ( ! isset( $_POST['input'] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload is decoded + sanitized field-by-field below.
		$raw = wp_unslash( $_POST['input'] );
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Pull a sanitized text string out of the decoded input, capped at
	 * MAX_FIELD_LENGTH mb-characters.
	 *
	 * @param array<string, mixed> $input
	 */
	public function string( array $input, string $key ): string {
		$value = $input[ $key ] ?? '';
		if ( ! is_string( $value ) ) {
			$value = is_scalar( $value ) ? (string) $value : '';
		}
		$cleaned = sanitize_text_field( $value );
		if ( mb_strlen( $cleaned ) > self::MAX_FIELD_LENGTH ) {
			$cleaned = mb_substr( $cleaned, 0, self::MAX_FIELD_LENGTH );
		}
		return $cleaned;
	}
}
