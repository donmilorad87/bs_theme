<?php
/**
 * "My account" for headless clients: identity, addresses, orders, messages, returns, credit slips, vouchers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller\Api;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Controller\PdfController;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Service\AccountService;
use BlazingSun\Store\Service\Api\ApiPolicy;
use BlazingSun\Store\Service\Api\ApiSerializer;
use BlazingSun\Store\Service\CheckoutPages;
use BlazingSun\Store\Service\OrderPresenter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Every route needs a signed-in customer (bearer token, or the WordPress cookie with the nonce) who is not a guest.
 * Ids in the path are only ever used through AccountService, which returns nothing for another customer's row, so a
 * customer can only ever see and change their own data. Writes go through the same services and form runner as the
 * account pages; no business rule lives here.
 */
final class AccountApiController {

	/**
	 * Constructor.
	 *
	 * @param ApiServices $services Services of the request.
	 * @param ApiAccess   $access   Caller checks.
	 */
	public function __construct(
		private readonly ApiServices $services,
		private readonly ApiAccess $access
	) {}

	/**
	 * Hooks into WordPress (nothing while the API is off).
	 */
	public function register(): void {
		if ( $this->access->headless() ) {
			add_action( 'rest_api_init', array( $this, 'routes' ) );
		}
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$order   = '/account/orders/(?P<id>[1-9][0-9]{0,9})';
		$address = '/account/addresses/(?P<id>[1-9][0-9]{0,9})';
		$this->route( '/account', 'GET', 'identity' );
		$this->route( '/account', 'PUT', 'save_identity', self::identity_args() );
		$this->route( '/account/addresses', 'GET', 'addresses' );
		$this->route( '/account/addresses', 'POST', 'create_address', self::address_args() );
		$this->route( $address, 'PUT', 'update_address', self::address_args() );
		$this->route( $address, 'DELETE', 'delete_address' );
		$this->route( '/account/orders', 'GET', 'orders', CatalogApiController::paging_args() );
		$this->route( $order, 'GET', 'order' );
		$this->route( $order . '/messages', 'POST', 'message', array( 'message' => self::text_arg( __( 'Message to the shop about this order.', 'bs-store' ), 1600, true ) ) );
		$this->route( $order . '/reorder', 'POST', 'reorder' );
		$this->route( '/account/returns', 'GET', 'returns' );
		$this->route(
			'/account/returns',
			'POST',
			'request_return',
			array(
				'id_order'   => array(
					'description' => __( 'Order to return products of.', 'bs-store' ),
					'type'        => 'integer',
					'required'    => true,
					'minimum'     => 1,
				),
				'quantities' => array(
					'description'          => __( 'Quantity to return per order line: {"<id_order_detail>": quantity}.', 'bs-store' ),
					'type'                 => 'object',
					'required'             => true,
					'additionalProperties' => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
				'question'   => self::text_arg( __( 'Why the products are returned.', 'bs-store' ), 1600, false ),
			)
		);
		$this->route( '/account/credit-slips', 'GET', 'slips' );
		$this->route( '/account/vouchers', 'GET', 'vouchers' );
	}

	/**
	 * Permission of the reads: signed-in customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_read( WP_REST_Request $request ) {
		$checked = $this->access->can_read( $request );

		return true !== $checked ? $checked : self::allowed( $this->access->customer() );
	}

	/**
	 * Permission of the changes: nonce rule, token, rate limit, signed-in customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function can_change( WP_REST_Request $request ) {
		$checked = $this->access->can_change( $request );

		return true !== $checked ? $checked : self::allowed( $this->access->customer() );
	}

	/**
	 * GET /account.
	 */
	public function identity(): WP_REST_Response {
		$view = $this->view( 'account_identity' );

		return ApiServices::fresh(
			array(
				'id'      => $this->customer()->id(),
				'email'   => $view['email'],
				'b2b'     => $view['b2b'],
				'genders' => $view['genders'],
			) + array_merge(
				$view['values'],
				array(
					'id_gender'  => (int) $view['values']['id_gender'],
					'newsletter' => '1' === (string) $view['values']['newsletter'],
					'optin'      => '1' === (string) $view['values']['optin'],
				)
			)
		);
	}

	/**
	 * PUT /account.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_identity( WP_REST_Request $request ) {
		// Fields not sent keep their value (the storefront form always sends them all).
		$current = $this->view( 'account_identity' )['values'];
		$errors  = $this->services->accounts()->save_identity( $this->customer(), array_intersect_key( self::input( $request ), $current ) + $current );

		return array() === $errors ? $this->identity() : ApiServices::invalid( $errors );
	}

	/**
	 * GET /account/addresses.
	 */
	public function addresses(): WP_REST_Response {
		return ApiServices::fresh( array_map( array( $this, 'address' ), $this->services->accounts()->addresses( $this->customer()->id() ) ) );
	}

	/**
	 * POST /account/addresses.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_address( WP_REST_Request $request ) {
		return $this->save_address( 0, $request, 201 );
	}

	/**
	 * PUT /account/addresses/<id>. An address an order was sent to is kept for that order: the changed one gets a new id.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_address( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( null === $this->services->accounts()->address( $this->customer()->id(), $id ) ) {
			return CatalogApiController::not_found();
		}

		return $this->save_address( $id, $request, 200 );
	}

	/**
	 * DELETE /account/addresses/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_address( WP_REST_Request $request ) {
		return $this->services->accounts()->delete_address( $this->customer()->id(), (int) $request['id'] )
			? ApiServices::fresh( array( 'deleted' => true ) )
			: CatalogApiController::not_found();
	}

	/**
	 * GET /account/orders.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function orders( WP_REST_Request $request ): WP_REST_Response {
		list( $page, $per_page ) = ApiPolicy::paging( (int) $request['page'], (int) $request['per_page'] );
		$orders                  = $this->services->accounts()->orders( $this->customer()->id() );
		$pages                   = $this->services->account_pages();
		$rows                    = array_map( static fn( $order ): array => array( 'id' => $order->id() ) + $pages->order_row( $order ), array_slice( $orders, ( $page - 1 ) * $per_page, $per_page ) );
		$response                = CatalogApiController::paged( $rows, count( $orders ), $per_page );
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}

	/**
	 * GET /account/orders/<id>: lines, totals, addresses, carrier and tracking, history, messages, returnable lines,
	 * documents.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function order( WP_REST_Request $request ) {
		$view  = $this->view( 'account_order', array( 'id_order' => (int) $request['id'] ) );
		$order = $this->services->accounts()->order( $this->customer()->id(), (int) $request['id'] );
		if ( ! empty( $view['not_found'] ) || null === $order ) {
			return CatalogApiController::not_found();
		}
		$returnable = array();
		foreach ( (array) $view['returnable'] as $id_detail => $line ) {
			$returnable[] = array( 'id_order_detail' => (int) $id_detail ) + $line;
		}

		return ApiServices::fresh(
			array( 'id' => $order->id() ) + $view['order'] + array(
				'returnable' => $returnable,
				'reorder'    => $view['reorder'],
				'documents'  => array( 'invoice' => ApiServices::invoice_url( $order ) ),
			)
		);
	}

	/**
	 * POST /account/orders/<id>/messages.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function message( WP_REST_Request $request ) {
		return $this->form(
			'message',
			array(
				'id_order' => (int) $request['id'],
				'message'  => (string) $request['message'],
			),
			fn(): WP_REST_Response => $this->order( $request ),
		);
	}

	/**
	 * POST /account/orders/<id>/reorder: the order's products go into the cart; answers with the cart.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reorder( WP_REST_Request $request ) {
		return $this->form( 'reorder', array( 'id_order' => (int) $request['id'] ), fn(): WP_REST_Response => $this->services->cart_api->respond( $this->services->checkout()->carts(), array(), true ) );
	}

	/**
	 * GET /account/returns.
	 */
	public function returns(): WP_REST_Response {
		return ApiServices::fresh( $this->view( 'account_returns' )['returns'] );
	}

	/**
	 * POST /account/returns.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function request_return( WP_REST_Request $request ) {
		return $this->form(
			'return',
			array(
				'id_order'   => (int) $request['id_order'],
				'quantities' => (array) $request['quantities'],
				'question'   => (string) $request['question'],
			),
			fn(): WP_REST_Response => $this->returns()
		);
	}

	/**
	 * GET /account/credit-slips (each with its PDF).
	 */
	public function slips(): WP_REST_Response {
		$accounts = $this->services->accounts();
		$id       = $this->customer()->id();
		$pdfs     = array();
		foreach ( $accounts->slips( $id ) as $slip ) {
			$order                        = $accounts->order( $id, (int) $slip->get( 'id_order' ) );
			$pdfs[ (string) $slip->id() ] = null === $order ? '' : PdfController::customer_url( 'order_slip', $order, $slip->id() );
		}

		return ApiServices::fresh( array_map( static fn( array $row ): array => $row + array( 'pdf' => $pdfs[ $row['id'] ] ?? '' ), $this->view( 'account_slips' )['slips'] ) );
	}

	/**
	 * GET /account/vouchers.
	 */
	public function vouchers(): WP_REST_Response {
		return ApiServices::fresh( $this->view( 'account_vouchers' )['vouchers'] );
	}

	/**
	 * One address for the API.
	 *
	 * @param Address $address Address of the customer.
	 * @return array<string,mixed>
	 */
	public function address( Address $address ): array {
		$row = array( 'id_address' => $address->id() );
		foreach ( AccountService::ADDRESS_FIELDS as $field ) {
			$row[ $field ] = $address->get( $field );
		}

		return ( new ApiSerializer( static fn(): ?array => null ) )->address( $row, OrderPresenter::address_lines( $address ) );
	}

	/**
	 * Saves an address of the customer.
	 *
	 * @param int             $id      Address, 0 for a new one.
	 * @param WP_REST_Request $request Request.
	 * @param int             $status  Status of a success.
	 * @return WP_REST_Response|WP_Error
	 */
	private function save_address( int $id, WP_REST_Request $request, int $status ) {
		$saved = $this->services->accounts()->save_address( $this->customer()->id(), $id, self::input( $request ) );
		if ( array() !== $saved['errors'] || null === $saved['address'] ) {
			return ApiServices::invalid( array() !== $saved['errors'] ? $saved['errors'] : array( 'address' => __( 'Your address could not be saved. Please try again.', 'bs-store' ) ) );
		}

		return ApiServices::fresh( $this->address( $saved['address'] ), $status );
	}

	/**
	 * Runs an account form of the storefront (CheckoutActions) and answers with $then() when it was accepted.
	 *
	 * @param string              $action Action.
	 * @param array<string,mixed> $input  Form values.
	 * @param \Closure            $then   fn(): WP_REST_Response.
	 * @return WP_REST_Response|WP_Error
	 */
	private function form( string $action, array $input, \Closure $then ) {
		$result = $this->services->actions()->run( $action, $input );
		if ( array() !== $result['errors'] ) {
			return isset( $result['errors']['form'] ) && 1 === count( $result['errors'] )
				? new WP_Error( 'bs_store_not_allowed', (string) $result['errors']['form'], array( 'status' => 404 ) )
				: ApiServices::invalid( $result['errors'] );
		}

		return $then();
	}

	/**
	 * An account page view of the customer, without the page keys.
	 *
	 * @param string              $route AccountPages route.
	 * @param array<string,mixed> $query id_order, id_address.
	 * @return array<string,mixed>
	 */
	private function view( string $route, array $query = array() ): array {
		return $this->services->account_pages()->view( $route, $this->customer(), $query, CheckoutPages::NO_FORM, '' );
	}

	/**
	 * The signed-in customer (the permission callback made sure there is one).
	 */
	private function customer(): Customer {
		$customer = $this->access->customer();
		if ( ! $customer instanceof Customer ) {
			// The permission callback refuses this case; reaching it is a bug.
			throw new \LogicException( 'No customer after the permission check.' );
		}

		return $customer;
	}

	/**
	 * Body of the request (JSON or form), unslashed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private static function input( WP_REST_Request $request ): array {
		$json = $request->get_json_params();

		return is_array( $json ) && array() !== $json ? $json : $request->get_body_params();
	}

	/**
	 * A WP_Error as it is, anything else as allowed.
	 *
	 * @param mixed $customer Customer or WP_Error.
	 * @return true|WP_Error
	 */
	private static function allowed( $customer ) {
		return $customer instanceof WP_Error ? $customer : true;
	}

	/**
	 * Registers one route.
	 *
	 * @param string                            $path     Path.
	 * @param string                            $method   HTTP method.
	 * @param string                            $callback Method of this class.
	 * @param array<string,array<string,mixed>> $args     Arguments.
	 */
	private function route( string $path, string $method, string $callback, array $args = array() ): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => array( $this, 'GET' === $method ? 'can_read' : 'can_change' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * Fields of an address (each checked by the address rules of the shop when saved).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function address_args(): array {
		$args = array();
		foreach ( ApiSerializer::ADDRESS_FIELDS as $field ) {
			$args[ $field ] = in_array( $field, array( 'id_country', 'id_state' ), true )
				? array(
					'type'    => 'integer',
					'minimum' => 0,
				)
				: array(
					'type'      => 'string',
					'maxLength' => 'other' === $field ? 300 : 128,
				);
		}
		$args['id_country']['required'] = true;

		return $args;
	}

	/**
	 * Personal details a customer may change (email and password: the theme's profile routes).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function identity_args(): array {
		$text = array(
			'type'      => 'string',
			'maxLength' => 128,
		);

		return array(
			'id_gender'  => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'firstname'  => $text,
			'lastname'   => $text,
			'birthday'   => array(
				'type'    => 'string',
				'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
			),
			'newsletter' => array( 'type' => 'boolean' ),
			'optin'      => array( 'type' => 'boolean' ),
			'company'    => $text,
			'siret'      => $text,
			'ape'        => $text,
			'website'    => $text,
		);
	}

	/**
	 * Text argument.
	 *
	 * @param string $description Description.
	 * @param int    $max         Longest text.
	 * @param bool   $required    Whether it must be sent.
	 * @return array<string,mixed>
	 */
	private static function text_arg( string $description, int $max, bool $required ): array {
		return array(
			'description' => $description,
			'type'        => 'string',
			'required'    => $required,
			'maxLength'   => $max,
		) + ( $required ? array( 'minLength' => 1 ) : array( 'default' => '' ) );
	}
}
