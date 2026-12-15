<?php
/**
 * HttpClient contract — single boundary for outbound HTTP.
 *
 * @package BlazingSun\Contracts\Http
 */

declare(strict_types=1);

namespace BlazingSun\Contracts\Http;

interface HttpClient {

	/**
	 * @param array{
	 *   timeout?: int,
	 *   sslverify?: bool,
	 *   blocking?: bool,
	 *   headers?: array<string, string>,
	 *   body?: string|array<string, mixed>,
	 * } $options
	 */
	public function get( string $url, array $options = array() ): HttpResponse;

	/**
	 * @param array{
	 *   timeout?: int,
	 *   sslverify?: bool,
	 *   headers?: array<string, string>,
	 *   body?: string|array<string, mixed>,
	 * } $options
	 */
	public function post( string $url, array $options = array() ): HttpResponse;
}
