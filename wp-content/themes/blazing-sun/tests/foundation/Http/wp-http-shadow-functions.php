<?php
/**
 * Namespace-scoped wp_remote_* shadows for WpHttpClient unit tests.
 *
 * PHP resolves namespaced function calls in two steps: it first looks up
 * `BlazingSun\Infrastructure\Http\<name>`, then falls back to global `\<name>`.
 * Defining the wp_remote_* functions in the SUT's namespace lets the test
 * intercept the calls without touching global scope or loading WordPress.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Http;

use BlazingSun\Tests\HttpRecorder;
use WP_Error;

function wp_remote_get( string $url, array $options = array() ): mixed {
	return HttpRecorder::record( 'get', $url, $options );
}

function wp_remote_post( string $url, array $options = array() ): mixed {
	return HttpRecorder::record( 'post', $url, $options );
}

function wp_remote_retrieve_response_code( $response ): int {
	if ( $response instanceof WP_Error ) {
		return 0;
	}
	return (int) ( $response['response']['code'] ?? 0 );
}

function wp_remote_retrieve_body( $response ): string {
	if ( $response instanceof WP_Error ) {
		return '';
	}
	return (string) ( $response['body'] ?? '' );
}

function wp_remote_retrieve_headers( $response ): array {
	if ( $response instanceof WP_Error ) {
		return array();
	}
	return (array) ( $response['headers'] ?? array() );
}
