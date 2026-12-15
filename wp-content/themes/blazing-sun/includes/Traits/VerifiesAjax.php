<?php

namespace BlazingSun\Traits;

/**
 * Shared AJAX request verification.
 *
 * Any class that handles wp_ajax_ actions can use this trait
 * instead of writing its own nonce + capability check.
 */
trait VerifiesAjax {

	/**
	 * Verify nonce and capability. Dies on failure.
	 *
	 * @param string $nonce_name The nonce action name.
	 * @param string $capability Required capability. Default 'manage_options'.
	 */
	protected function verify_ajax( string $nonce_name, string $capability = 'manage_options' ): void {
		if ( ! isset( $_POST['nonce'] ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), $nonce_name )
		) {
			wp_send_json_error( array( 'message' => __( 'Invalid nonce.', 'blazing-sun' ) ) );
		}

		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'blazing-sun' ) ) );
		}
	}

	/**
	 * Parse JSON from the 'input' POST field.
	 *
	 * @return array Decoded data or empty array.
	 */
	protected function parse_input(): array {
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '{}';

		if ( ! is_string( $raw ) ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Get a sanitized string from parsed input.
	 *
	 * @param array  $input Parsed input array.
	 * @param string $key   Key to retrieve.
	 * @param string $default_value Default value.
	 * @return string
	 */
	protected function input_string( array $input, string $key, string $default_value = '' ): string {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
			return $default_value;
		}

		return sanitize_text_field( $input[ $key ] );
	}

	/**
	 * Get an integer from parsed input.
	 *
	 * @param array  $input   Parsed input array.
	 * @param string $key     Key to retrieve.
	 * @param int    $default_value Default value.
	 * @return int
	 */
	protected function input_int( array $input, string $key, int $default_value = 0 ): int {
		if ( ! isset( $input[ $key ] ) ) {
			return $default_value;
		}

		return (int) $input[ $key ];
	}

	/**
	 * Get a boolean from parsed input.
	 *
	 * @param array  $input   Parsed input array.
	 * @param string $key     Key to retrieve.
	 * @param bool   $default_value Default value.
	 * @return bool
	 */
	protected function input_bool( array $input, string $key, bool $default_value = false ): bool {
		if ( ! array_key_exists( $key, $input ) ) {
			return $default_value;
		}

		return (bool) $input[ $key ];
	}
}
