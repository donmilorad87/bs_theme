<?php

namespace BlazingSun\RestApi;

use BlazingSun\Contracts\RestEndpoint;

/**
 * Base class for REST API endpoints.
 *
 * Subclasses define namespace(), route(), method(), args(), and handle().
 * Registration logic lives here — subclasses stay lean.
 */
abstract class AbstractEndpoint implements RestEndpoint {

	/**
	 * REST namespace (e.g. 'blazing-sun/v1').
	 */
	abstract protected function namespace(): string;

	/**
	 * Route path (e.g. '/search').
	 */
	abstract protected function route(): string;

	/**
	 * HTTP method constant (WP_REST_Server::READABLE, CREATABLE, etc.).
	 */
	abstract protected function method(): string;

	/**
	 * Endpoint argument definitions.
	 *
	 * @return array
	 */
	protected function args(): array {
		return array();
	}

	/**
	 * Permission callback. Override to require auth.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return bool|\WP_Error
	 */
	public function permission( \WP_REST_Request $request ) {
		return true;
	}

	/**
	 * Register this endpoint with WordPress.
	 */
	public function register(): void {
		register_rest_route(
			$this->namespace(),
			$this->route(),
			array(
				'methods'             => $this->method(),
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => $this->args(),
			)
		);
	}
}
