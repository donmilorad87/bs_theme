<?php
/**
 * Checkout for headless clients: the whole checkout state, order placing answers, confirmation, guest tracking and the
 * app's own return address after a hosted payment page.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller\Api;

use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\Api\ApiPolicy;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\Throttle;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The forms themselves stay POST /checkout/<action> (Controller\CheckoutController, shared with the storefront script);
 * this class adds the reads around them and, for an app (no cookie, no nonce), extends their answers additively.
 */
final class CheckoutApiController {

	/** Option holding an app's return address for a cart, until the customer comes back from the gateway. */
	public const RETURN_OPTION = 'bs_store_api_return_';

	/** Guest tracking tries per address and window (as the tracking page). */
	private const TRACKING_LIMIT = 10;

	private const TRACKING_WINDOW = 900;

	/**
	 * Order created during this request (action bs_store_order_created).
	 *
	 * @var Order|null
	 */
	private ?Order $created = null;

	/**
	 * Cart and key of a payment return request.
	 *
	 * @var array{0:int,1:string}|null
	 */
	private ?array $returning = null;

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
		if ( ! $this->access->headless() ) {
			return;
		}
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'bs_store_order_created', array( $this, 'remember_order' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'before_form' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( $this, 'after_form' ), 10, 3 );
		add_filter( 'rest_pre_dispatch', array( $this, 'watch_return' ), 10, 3 );
		add_filter( 'bs_store_payment_return_url', array( $this, 'app_return_url' ), 20, 2 );
		add_filter( 'bs_store_payment_return_checked', array( $this, 'return_checked' ), 10, 2 );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			'/checkout',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'state' ),
				'permission_callback' => array( $this->access, 'can_read' ),
			)
		);
		register_rest_route(
			CartController::API_NAMESPACE,
			'/orders/confirmation',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'confirmation' ),
				'permission_callback' => array( $this->access, 'can_read' ),
				'args'                => array(
					'id_order' => array(
						'description' => __( 'Order id from the order answer or the payment return.', 'bs-store' ),
						'type'        => 'integer',
						'required'    => true,
						'minimum'     => 1,
					),
					'key'      => array(
						'description' => __( 'Order key from the same place.', 'bs-store' ),
						'type'        => 'string',
						'required'    => true,
						'pattern'     => '^[A-Za-z0-9]{1,64}$',
					),
				),
			)
		);
		register_rest_route(
			CartController::API_NAMESPACE,
			'/guest-tracking',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'tracking' ),
				'permission_callback' => array( $this->access, 'can_change' ),
				'args'                => array(
					'reference' => array(
						'description' => __( 'Order reference.', 'bs-store' ),
						'type'        => 'string',
						'required'    => true,
						'minLength'   => 1,
						'maxLength'   => 32,
					),
					'email'     => array(
						'description' => __( 'Email address used for the order.', 'bs-store' ),
						'type'        => 'string',
						'format'      => 'email',
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * GET /checkout: everything the checkout shows, and what is still missing before the order can be placed.
	 */
	public function state(): WP_REST_Response {
		$view    = $this->services->checkout_pages()->checkout( '', array(), array() );
		$missing = ApiPolicy::missing( (array) $view['facts'] );
		$methods = array();
		foreach ( (array) $view['methods'] as $id => $method ) {
			$methods[] = array( 'id' => (string) $id ) + $method;
		}
		$saved = array();
		foreach ( (array) $view['saved_addresses'] as $id => $address ) {
			$saved[] = array(
				'id'    => (int) $id,
				'alias' => (string) $address['alias'],
				'lines' => (array) $address['lines'],
			);
		}
		$guest = ! empty( $view['customer']['is_guest'] );

		return ApiServices::fresh(
			array(
				'step'            => $view['step'],
				'flow'            => $view['one_page'] ? 'one_page' : 'five_steps',
				'done'            => $view['done'],
				'missing'         => array_map(
					static fn( string $code ): array => array(
						'code'    => $code,
						'message' => ApiPolicy::missing_message( $code ),
					),
					$missing
				),
				'can_place'       => array() === array_diff( $missing, array( 'tos' ) ),
				'cart'            => $view['summary'],
				'vouchers'        => $view['vouchers'],
				'offers'          => $view['offers'],
				'cart_errors'     => $view['cart_errors'],
				'customer'        => $view['customer'],
				'signed_in'       => $view['logged_in'],
				'guest_enabled'   => $view['guest_enabled'],
				'addresses'       => array(
					'saved'          => $saved,
					'id_delivery'    => $view['id_delivery'],
					'id_invoice'     => $view['id_invoice'],
					'same_address'   => $view['same_address'],
					'delivery'       => $guest ? $view['delivery'] : null,
					'invoice'        => $guest ? $view['invoice'] : null,
					'b2b'            => $view['b2b'],
					'phone_required' => $view['phone_required'],
				),
				'carriers'        => array_values( (array) $view['carriers'] ),
				'gift'            => $view['gift'],
				'recyclable'      => $view['recyclable'],
				'separate'        => $view['separate'],
				'payment_methods' => $methods,
				'terms'           => $view['tos'],
				'note'            => $view['note'],
			)
		);
	}

	/**
	 * GET /orders/confirmation: the order of an id and key (what the confirmation page shows).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function confirmation( WP_REST_Request $request ) {
		$services = ( $this->services->orders() )();
		$order    = $services->orders->find_by_key( (int) $request['id_order'], (string) $request['key'] );
		if ( null === $order ) {
			return CatalogApiController::not_found();
		}

		return ApiServices::fresh( self::order( $order ) + array( 'instructions' => $services->payments->instructions( $order ) ) );
	}

	/**
	 * POST /guest-tracking: a guest's order from its reference and email (a registered customer signs in instead).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function tracking( WP_REST_Request $request ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! ( new Throttle( 'tracking', self::TRACKING_LIMIT, self::TRACKING_WINDOW ) )->hit( $ip ) ) {
			return new WP_Error( 'bs_store_too_many', __( 'Too many requests. Please wait a minute and try again.', 'bs-store' ), array( 'status' => 429 ) );
		}
		$order = $this->services->accounts()->order_by_reference( sanitize_text_field( (string) $request['reference'] ), sanitize_email( (string) $request['email'] ) );
		$owner = null === $order ? null : Customer::find( (int) $order->get( 'id_customer' ) );
		if ( null === $order ) {
			return new WP_Error( 'bs_store_not_found', __( 'No order matches this reference and email address.', 'bs-store' ), array( 'status' => 404 ) );
		}
		if ( null !== $owner && 1 !== (int) $owner->get( 'is_guest' ) ) {
			return new WP_Error( 'bs_store_login', __( 'This order belongs to an account. Please sign in to see it.', 'bs-store' ), array( 'status' => 403 ) );
		}

		return ApiServices::fresh( array( 'id' => $order->id() ) + $this->services->checkout_pages()->order_part( $order ) );
	}

	/**
	 * Action bs_store_order_created.
	 *
	 * @param mixed $order Order.
	 */
	public function remember_order( $order ): void {
		if ( $order instanceof Order ) {
			$this->created = $order;
		}
	}

	/**
	 * Filter rest_request_before_callbacks: POST /checkout/order with an app's return_url — refused unless listed in
	 * BS_API_RETURN_URLS (no open redirect); a listed one is kept for the cart until the customer comes back.
	 *
	 * @param mixed $response Response so far.
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public function before_form( $response, $handler, $request ) {
		unset( $handler );
		if ( null !== $response || ! self::is_order_form( $request ) ) {
			return $response;
		}
		$url = $request->get_param( 'return_url' );
		if ( null === $url || '' === $url ) {
			return $response;
		}
		$url = is_string( $url ) ? trim( $url ) : '';
		if ( ! ApiPolicy::return_url_allowed( $url, $this->return_prefixes() ) ) {
			return new WP_Error( 'bs_store_return_url', __( 'This return address is not allowed.', 'bs-store' ), array( 'status' => 400 ) );
		}
		$cart = $this->services->checkout()->cart();
		if ( null !== $cart && ! update_option( self::RETURN_OPTION . $cart->id(), $url, false ) && get_option( self::RETURN_OPTION . $cart->id() ) !== $url ) {
			self::log( 'Saving the app return address of cart ' . $cart->id() . ' failed.' );
		}

		return $response;
	}

	/**
	 * Filter rest_post_dispatch: the answer of POST /checkout/order gains status (placed | redirect | pending | error),
	 * the order with its key and payment instructions, or the gateway url. For an app, a refused form is a 422 with
	 * code, message and data.errors (the storefront keeps the 200 it reads).
	 *
	 * @param mixed $response Response.
	 * @param mixed $server   Server.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public function after_form( $response, $server, $request ) {
		unset( $server );
		if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request || ! preg_match( '#^/' . preg_quote( CartController::API_NAMESPACE, '#' ) . '/(checkout|account)/[a-z_]+$#', (string) $request->get_route() ) || 'POST' !== $request->get_method() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || ! array_key_exists( 'ok', $data ) ) {
			return $response;
		}
		if ( self::is_order_form( $request ) ) {
			$data += $this->order_outcome( (bool) $data['ok'], (string) $data['redirect'] );
		}
		if ( ! $data['ok'] && ! $this->access->cookie_mode() ) {
			$errors = (array) $data['errors'];
			$first  = (string) reset( $errors );
			$data  += array(
				'code'    => 'bs_store_invalid',
				'message' => '' !== $first ? $first : __( 'Please check the form.', 'bs-store' ),
				'data'    => array(
					'status' => 422,
					'errors' => (object) $errors,
				),
			);
			$response->set_status( 422 );
		}
		$response->set_data( $data );

		return $response;
	}

	/**
	 * Filter rest_pre_dispatch: notes the cart of a customer coming back from a payment gateway.
	 *
	 * @param mixed $result  Response so far.
	 * @param mixed $server  Server.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function watch_return( $result, $server, $request ) {
		unset( $server );
		if ( $request instanceof WP_REST_Request && str_starts_with( (string) $request->get_route(), '/' . CartController::API_NAMESPACE . '/payment/return/' ) ) {
			$this->returning = array( absint( $request->get_param( 'id_cart' ) ), sanitize_text_field( (string) $request->get_param( 'key' ) ) );
		}

		return $result;
	}

	/**
	 * Filter bs_store_payment_return_url (after the checkout's): a cart whose app gave its own return address goes back
	 * there with status, id_order and key. The cart key of the return must match, so nobody else can use it.
	 *
	 * @param mixed         $url    Address so far.
	 * @param PaymentResult $result Result.
	 */
	public function app_return_url( $url, PaymentResult $result ): string {
		$id_cart = null !== $result->order ? (int) $result->order->get( 'id_cart' ) : (int) ( $this->returning[0] ?? 0 );
		$app     = $id_cart > 0 ? (string) get_option( self::RETURN_OPTION . $id_cart, '' ) : '';
		$cart    = '' === $app ? null : Cart::find( $id_cart );
		if ( null === $cart || null === $this->returning || ! CartRules::key_matches( (string) $cart->get( 'secure_key' ), $this->returning[1] ) || ! ApiPolicy::return_url_allowed( $app, $this->return_prefixes() ) ) {
			return (string) $url;
		}
		delete_option( self::RETURN_OPTION . $id_cart );

		return add_query_arg(
			array(
				'status'   => $result->type,
				'id_order' => null === $result->order ? 0 : $result->order->id(),
				'key'      => null === $result->order ? '' : (string) $result->order->get( 'secure_key' ),
			),
			$app
		);
	}

	/**
	 * Filter bs_store_payment_return_checked: an address on the BS_API_RETURN_URLS list may leave the site (an app's deep link).
	 *
	 * @param mixed  $checked Whether already checked.
	 * @param string $url     Address.
	 */
	public function return_checked( $checked, string $url ): bool {
		return true === $checked || ApiPolicy::return_url_allowed( $url, $this->return_prefixes() );
	}

	/**
	 * Order part of a POST /checkout/order answer.
	 *
	 * @param bool   $ok       Whether the form was accepted.
	 * @param string $redirect Where the storefront goes next.
	 * @return array<string,mixed>
	 */
	private function order_outcome( bool $ok, string $redirect ): array {
		if ( $ok && null !== $this->created ) {
			$services = ( $this->services->orders() )();
			// Paid on the spot: no gateway will send the customer back.
			delete_option( self::RETURN_OPTION . (int) $this->created->get( 'id_cart' ) );

			return array(
				'status'       => PaymentResult::PLACED,
				'order'        => self::order( $this->created ),
				'instructions' => $services->payments->instructions( $this->created ),
			);
		}
		if ( $ok && '' !== $redirect && wp_parse_url( $redirect, PHP_URL_HOST ) !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			return array(
				'status' => PaymentResult::REDIRECT,
				'url'    => $redirect,
			);
		}

		return array( 'status' => $ok ? PaymentResult::PENDING : 'error' );
	}

	/**
	 * An order for the API: id, key and the confirmation route next to what the confirmation page shows.
	 *
	 * @param Order $order Order.
	 * @return array<string,mixed>
	 */
	private static function order( Order $order ): array {
		$key = (string) $order->get( 'secure_key' );

		return array(
			'id'               => $order->id(),
			'key'              => $key,
			'confirmation_url' => add_query_arg(
				array(
					'id_order' => $order->id(),
					'key'      => $key,
				),
				rest_url( CartController::API_NAMESPACE . '/orders/confirmation' )
			),
			'invoice_url'      => ApiServices::invoice_url( $order ),
		) + OrderPresenter::present( $order );
	}

	/**
	 * Whether a request is POST /checkout/order.
	 *
	 * @param mixed $request Request.
	 */
	private static function is_order_form( $request ): bool {
		return $request instanceof WP_REST_Request && 'POST' === $request->get_method() && '/' . CartController::API_NAMESPACE . '/checkout/order' === $request->get_route();
	}

	/**
	 * Listed return address prefixes (BS_API_RETURN_URLS).
	 *
	 * @return string[]
	 */
	private function return_prefixes(): array {
		return ApiPolicy::split_list( (string) $this->services->config()->get( 'BS_API_RETURN_URLS', '' ) );
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What happened.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- API failures must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
