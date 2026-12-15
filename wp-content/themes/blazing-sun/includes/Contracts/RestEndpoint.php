<?php

namespace BlazingSun\Contracts;

interface RestEndpoint {

	/**
	 * Register this endpoint with the WordPress REST API.
	 */
	public function register(): void;

	/**
	 * Handle an incoming request.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request );
}
