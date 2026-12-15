<?php
/**
 * WpHttpClient — HttpClient adapter backed by `wp_remote_get`/`wp_remote_post`.
 *
 * @package BlazingSun\Infrastructure\Http
 */

declare(strict_types=1);

namespace BlazingSun\Infrastructure\Http;

use BlazingSun\Contracts\Http\HttpClient;
use BlazingSun\Contracts\Http\HttpResponse;
use WP_Error;

final class WpHttpClient implements HttpClient {

	public function get( string $url, array $options = array() ): HttpResponse {
		return $this->dispatch( 'get', $url, $options );
	}

	public function post( string $url, array $options = array() ): HttpResponse {
		return $this->dispatch( 'post', $url, $options );
	}

	private function dispatch( string $method, string $url, array $options ): HttpResponse {
		$response = 'post' === $method
			? wp_remote_post( $url, $options )
			: wp_remote_get( $url, $options );

		if ( $response instanceof WP_Error ) {
			return new HttpResponse(
				status_code: 0,
				body: '',
				error: $response->get_error_message(),
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$body    = (string) wp_remote_retrieve_body( $response );
		$headers = (array) wp_remote_retrieve_headers( $response );

		return new HttpResponse(
			status_code: $status,
			body: $body,
			headers: $headers,
		);
	}
}
