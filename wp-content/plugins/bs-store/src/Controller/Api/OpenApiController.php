<?php
/**
 * GET bs-store-front/v1/openapi.json: an OpenAPI 3.1 description of the namespace, made from the registered routes.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller\Api;

use BlazingSun\Store\Controller\CartController;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Paths, methods and parameters come from each route's "args" (so they never drift from the code); answers are
 * described once, generically — docs/API.md shows an example of every answer.
 * shortcut: no per-route response schemas; add them next to each controller if a client generator needs typed models.
 */
final class OpenApiController {

	/**
	 * Constructor.
	 *
	 * @param ApiAccess $access Caller checks.
	 */
	public function __construct( private readonly ApiAccess $access ) {}

	/**
	 * Hooks into WordPress (nothing while the API is off).
	 */
	public function register(): void {
		if ( $this->access->headless() ) {
			add_action( 'rest_api_init', array( $this, 'routes' ) );
		}
	}

	/**
	 * Registers the route.
	 */
	public function routes(): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			'/openapi.json',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'document' ),
				'permission_callback' => array( $this->access, 'can_read' ),
			)
		);
	}

	/**
	 * The document.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function document( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$paths = array();
		foreach ( rest_get_server()->get_routes( CartController::API_NAMESPACE ) as $route => $handlers ) {
			$path = (string) preg_replace( '/\(\?P<([a-z_]+)>[^)]*\)/', '{$1}', substr( (string) $route, strlen( '/' . CartController::API_NAMESPACE ) ) );
			if ( '' === $path || '/openapi.json' === $path ) {
				continue;
			}
			$choices = array();
			// A path part written as a list of words (e.g. the form actions) becomes an enum.
			preg_match_all( '/\(\?P<([a-z_]+)>([a-z_|]+)\)/', (string) $route, $choices, PREG_SET_ORDER );
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( (array) ( $handler['methods'] ?? array() ) ) as $method ) {
					$paths[ $path ][ strtolower( (string) $method ) ] = self::operation( $path, (string) $method, (array) ( $handler['args'] ?? array() ), array_column( $choices, 2, 1 ) );
				}
			}
		}
		ksort( $paths );

		return new WP_REST_Response(
			array(
				'openapi'    => '3.1.0',
				'info'       => array(
					'title'   => 'BS Store API',
					'version' => '1',
				),
				'servers'    => array( array( 'url' => rest_url( CartController::API_NAMESPACE ) ) ),
				'paths'      => $paths,
				'components' => self::components(),
			)
		);
	}

	/**
	 * One operation.
	 *
	 * @param string                            $path   Path with {placeholders}.
	 * @param string                            $method HTTP method.
	 * @param array<string,array<string,mixed>> $args   Route arguments.
	 * @param array<string,string>              $lists  Path parts with a fixed list of words: name => "a|b|c".
	 * @return array<string,mixed>
	 */
	private static function operation( string $path, string $method, array $args, array $lists ): array {
		$in_path = array();
		preg_match_all( '/\{([a-z_]+)\}/', $path, $in_path );
		$params = array();
		$body   = array();
		foreach ( $args as $name => $arg ) {
			$schema = array_intersect_key( $arg, array_flip( array( 'type', 'enum', 'minimum', 'maximum', 'minLength', 'maxLength', 'pattern', 'items', 'maxItems', 'default', 'format', 'additionalProperties' ) ) );
			if ( in_array( $name, $in_path[1], true ) || in_array( $method, array( 'GET', 'DELETE' ), true ) ) {
				$params[] = array(
					'name'        => $name,
					'in'          => in_array( $name, $in_path[1], true ) ? 'path' : 'query',
					'required'    => ! empty( $arg['required'] ) || in_array( $name, $in_path[1], true ),
					'description' => (string) ( $arg['description'] ?? '' ),
					'schema'      => $schema,
				);
			} else {
				$body['properties'][ $name ] = $schema + array( 'description' => (string) ( $arg['description'] ?? '' ) );
				if ( ! empty( $arg['required'] ) ) {
					$body['required'][] = $name;
				}
			}
		}
		foreach ( array_diff( $in_path[1], array_keys( $args ) ) as $name ) {
			$params[] = array(
				'name'     => $name,
				'in'       => 'path',
				'required' => true,
				'schema'   => isset( $lists[ $name ] ) ? array(
					'type' => 'string',
					'enum' => explode( '|', $lists[ $name ] ),
				) : array( 'type' => 'id' === $name || str_starts_with( $name, 'id_' ) ? 'integer' : 'string' ),
			);
		}
		$operation = array(
			'parameters' => $params,
			'responses'  => array(
				'200'     => array( '$ref' => '#/components/responses/Ok' ),
				'default' => array( '$ref' => '#/components/responses/Error' ),
			),
			'security'   => array( (object) array(), array( 'bearer' => array() ), array( 'cart' => array() ) ),
		);
		if ( array() !== $body ) {
			$operation['requestBody'] = array( 'content' => array( 'application/json' => array( 'schema' => array( 'type' => 'object' ) + $body ) ) );
		}

		return $operation;
	}

	/**
	 * Shared parts: security schemes and the two answers.
	 *
	 * @return array<string,mixed>
	 */
	private static function components(): array {
		return array(
			'securitySchemes' => array(
				'bearer' => array(
					'type'         => 'http',
					'scheme'       => 'bearer',
					'bearerFormat' => 'JWT',
					'description'  => 'Token from POST /wp-json/blazing-sun-auth/v1/login.',
				),
				'cart'   => array(
					'type'        => 'apiKey',
					'in'          => 'header',
					'name'        => ApiAccess::HEADER_CART,
					'description' => 'Cart token "<id_cart>:<key>" returned by every cart answer (body cart_token and header X-BS-Cart).',
				),
			),
			'responses'       => array(
				'Ok'    => array(
					'description' => 'JSON answer; see docs/API.md for an example of each route. Lists send X-WP-Total and X-WP-TotalPages.',
					'content'     => array( 'application/json' => array( 'schema' => array() ) ),
				),
				'Error' => array(
					'description' => 'Error: {code, message, data: {status, errors?: {field: message}}}.',
					'content'     => array(
						'application/json' => array(
							'schema' => array(
								'type'       => 'object',
								'required'   => array( 'code', 'message', 'data' ),
								'properties' => array(
									'code'    => array( 'type' => 'string' ),
									'message' => array( 'type' => 'string' ),
									'data'    => array(
										'type'       => 'object',
										'properties' => array(
											'status' => array( 'type' => 'integer' ),
											'errors' => array(
												'type' => 'object',
												'additionalProperties' => array( 'type' => 'string' ),
											),
										),
									),
								),
							),
						),
					),
				),
			),
		);
	}
}
