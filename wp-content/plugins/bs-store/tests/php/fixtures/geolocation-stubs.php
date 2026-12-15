<?php
/**
 * WordPress file helpers used by Service\Geolocation\CountryDatabase, for the offline tests.
 *
 * @package BlazingSun\Store
 */

// phpcs:disable -- test doubles for WordPress functions.

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( string $target ): bool {
		return is_dir( $target ) || mkdir( $target, 0777, true );
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( int $length = 12, bool $special_chars = true, bool $extra_special_chars = false ): string {
		return substr( str_repeat( bin2hex( random_bytes( 32 ) ), 2 ), 0, $length );
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( string $file ): void {
		if ( is_file( $file ) ) {
			unlink( $file );
		}
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public function __construct( public string $code = '', public string $message = '' ) {}

		public function get_error_message(): string {
			return $this->message;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	/**
	 * Records the call in $GLOBALS['bs_store_test_http']['calls'] and returns the next queued response
	 * (an array, a WP_Error, or a callable( $url, $args ) returning one).
	 */
	function wp_remote_get( string $url, array $args = array() ) {
		$GLOBALS['bs_store_test_http']['calls'][] = array( $url, $args );
		$next = array_shift( $GLOBALS['bs_store_test_http']['responses'] );
		if ( is_callable( $next ) ) {
			$next = $next( $url, $args );
		}

		return $next ?? new WP_Error( 'http_request_failed', 'no queued response' );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return is_array( $response ) ? (int) ( $response['response']['code'] ?? 0 ) : '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	function wp_remote_retrieve_header( $response, string $header ) {
		return is_array( $response ) ? ( $response['headers'][ strtolower( $header ) ] ?? '' ) : '';
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ): string {
		return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
	}
}

if ( ! function_exists( 'wp_tempnam' ) ) {
	function wp_tempnam( string $filename = '' ): string {
		return (string) tempnam( sys_get_temp_dir(), 'bsdl' );
	}
}
