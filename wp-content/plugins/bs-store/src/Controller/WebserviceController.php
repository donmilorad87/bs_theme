<?php
/**
 * Store API for other programs (an ERP): /wp-json/bs-store/v1/<resource>[/<id>], JSON only.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\WebserviceAuth;
use BlazingSun\Store\Service\WebserviceResources;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Serves every model in Service\WebserviceResources. Each request needs an active key with permission for the
 * resource and method; the whole API is off unless BS_WEBSERVICE is on.
 */
final class WebserviceController {

	public const API_NAMESPACE  = 'bs-store/v1';
	private const MAX_PER_PAGE  = 100;
	private const READ_ONLY     = array( 'deleted', 'date_add', 'date_upd' );
	private const DENIED_STATUS = array(
		'disabled'  => 503,
		'no_key'    => 401,
		'bad_key'   => 401,
		'forbidden' => 403,
	);

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'application_password_is_api_request', array( $this, 'skip_application_passwords' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$auth = array( $this, 'allowed' );
		register_rest_route(
			self::API_NAMESPACE,
			'/(?P<resource>[a-z_]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'list_rows' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_row' ),
					'permission_callback' => $auth,
				),
			)
		);
		register_rest_route(
			self::API_NAMESPACE,
			'/(?P<resource>[a-z_]+)/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_row' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_row' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_row' ),
					'permission_callback' => $auth,
				),
			)
		);
	}

	/**
	 * The store key travels as the HTTP Basic user name; without this WordPress would try it as a
	 * user login (application passwords) and refuse the request before our permission check.
	 *
	 * @param bool $is_api_request Whether WordPress treats the request as an API request.
	 */
	public function skip_application_passwords( bool $is_api_request ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only reads which address was asked for.
		$uri   = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : '';
		// phpcs:enable
		$ours = '/' . self::API_NAMESPACE . '/';

		return str_contains( $uri, $ours ) || str_starts_with( $route, $ours ) ? false : $is_api_request;
	}

	/**
	 * Permission check: API on, active key, permission for this resource and method.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function allowed( WP_REST_Request $request ) {
		$key = WebserviceAuth::key_from_headers( (string) $request->get_header( 'authorization' ), (string) $request->get_header( 'x_bs_store_key' ) );
		if ( '' === $key && isset( $_SERVER['PHP_AUTH_USER'] ) ) {
			// PHP fills this from Basic auth even when the server hides the Authorization header.
			$key = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) );
		}
		$enabled  = '1' === $this->config->get( 'BS_WEBSERVICE', '0' );
		$account  = $enabled ? WebserviceAuth::account( $key ) : null;
		$decision = WebserviceAuth::decide( $enabled, $key, $account, (string) $request['resource'], $request->get_method() );
		if ( '' === $decision ) {
			return true;
		}
		$messages = array(
			'disabled'  => __( 'The webservice is switched off.', 'bs-store' ),
			'no_key'    => __( 'Send a webservice key.', 'bs-store' ),
			'bad_key'   => __( 'This key is unknown or disabled.', 'bs-store' ),
			'forbidden' => __( 'This key may not do this on this resource.', 'bs-store' ),
		);

		return new WP_Error( 'bs_store_' . $decision, $messages[ $decision ], array( 'status' => self::DENIED_STATUS[ $decision ] ) );
	}

	/**
	 * GET /<resource>: one page of rows. Query: page, per_page (max 100), sort, order (asc|desc), filter[column]=value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_rows( WP_REST_Request $request ) {
		$model = $this->model( $request );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		$fields   = $model::definition()['fields'];
		$filter   = is_array( $request['filter'] ) ? array_filter( $request['filter'], 'is_scalar' ) : array();
		$page     = max( 1, absint( $request['page'] ?? 1 ) );
		$per_page = min( self::MAX_PER_PAGE, max( 1, absint( $request['per_page'] ?? 50 ) ) );
		$result   = $model::paginate(
			array(
				'where'    => array_map( 'sanitize_text_field', array_intersect_key( $filter, $fields ) ),
				'orderby'  => sanitize_key( (string) ( $request['sort'] ?? '' ) ),
				'order'    => sanitize_key( (string) ( $request['order'] ?? 'asc' ) ),
				'per_page' => $per_page,
				'paged'    => $page,
			)
		);

		return new WP_REST_Response(
			array(
				'items'    => array_map( array( $this, 'export' ), $result['rows'] ),
				'total'    => $result['total'],
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
	}

	/**
	 * GET /<resource>/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_row( WP_REST_Request $request ) {
		$row = $this->row( $request );

		return is_wp_error( $row ) ? $row : new WP_REST_Response( $this->export( $row ) );
	}

	/**
	 * POST /<resource>: creates a row from a JSON body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_row( WP_REST_Request $request ) {
		$model = $this->model( $request );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		$row = new $model();

		return $this->write( $row, $request, 201 );
	}

	/**
	 * PUT /<resource>/<id>: changes the columns sent in the JSON body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_row( WP_REST_Request $request ) {
		$row = $this->row( $request );

		return is_wp_error( $row ) ? $row : $this->write( $row, $request, 200 );
	}

	/**
	 * DELETE /<resource>/<id>. The model's own rules apply (the default shop stays, for one).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_row( WP_REST_Request $request ) {
		$row = $this->row( $request );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row->delete() ) {
			return new WP_Error( 'bs_store_not_deleted', __( 'This item cannot be deleted, for example the default shop or a shop group that still has shops.', 'bs-store' ), array( 'status' => 409 ) );
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $row->id(),
			)
		);
	}

	/**
	 * Sets the posted columns, validates and saves.
	 *
	 * @param ObjectModel     $row     Row.
	 * @param WP_REST_Request $request Request.
	 * @param int             $status  HTTP status on success.
	 * @return WP_REST_Response|WP_Error
	 */
	private function write( ObjectModel $row, WP_REST_Request $request, int $status ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'bs_store_json', __( 'Send the item as a JSON object.', 'bs-store' ), array( 'status' => 400 ) );
		}
		$writable = array_diff_key( $row::definition()['fields'], array_flip( self::READ_ONLY ) );
		foreach ( array_intersect_key( $body, $writable ) as $field => $value ) {
			$row->set( (string) $field, $value );
		}
		$errors = $row->validate();
		if ( array() !== $errors ) {
			return new WP_Error(
				'bs_store_invalid',
				__( 'Some values are missing or not valid.', 'bs-store' ),
				array(
					'status' => 400,
					'fields' => $errors,
				)
			);
		}
		if ( ! $row->save() ) {
			return new WP_Error( 'bs_store_not_saved', __( 'The item could not be saved.', 'bs-store' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( $this->export( $row ), $status );
	}

	/**
	 * Model class of the requested resource.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return class-string<ObjectModel>|WP_Error
	 */
	private function model( WP_REST_Request $request ) {
		$model = WebserviceResources::model( (string) $request['resource'] );

		return null === $model ? new WP_Error( 'bs_store_unknown_resource', __( 'Unknown resource.', 'bs-store' ), array( 'status' => 404 ) ) : $model;
	}

	/**
	 * The requested row; a soft-deleted row counts as gone.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return ObjectModel|WP_Error
	 */
	private function row( WP_REST_Request $request ) {
		$model = $this->model( $request );
		if ( is_wp_error( $model ) ) {
			return $model;
		}
		$row     = $model::find( absint( $request['id'] ) );
		$deleted = null !== $row && isset( $model::definition()['fields']['deleted'] ) && 1 === $row->get( 'deleted' );

		return null === $row || $deleted ? new WP_Error( 'bs_store_not_found', __( 'No such item.', 'bs-store' ), array( 'status' => 404 ) ) : $row;
	}

	/**
	 * A row as JSON-ready data: primary key first, then every column.
	 *
	 * @param ObjectModel $row Row.
	 * @return array<string,int|float|string>
	 */
	private function export( ObjectModel $row ): array {
		$definition = $row::definition();
		$data       = array( $definition['primary'] => $row->id() );
		foreach ( array_keys( $definition['fields'] ) as $field ) {
			$data[ $field ] = $row->get( $field );
		}

		return $data;
	}
}
