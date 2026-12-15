<?php
/**
 * Public payment endpoints: gateway notifications and the customer's return from a gateway.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\StoreLinks;
use Closure;
use WP_REST_Request;
use WP_REST_Response;

/**
 * POST bs-store-front/v1/payment/webhook/<method>: no nonce and no login — the method checks the gateway's signature
 * on the raw body. GET bs-store-front/v1/payment/return/<method>: the gateway sends the customer here; the answer is a
 * redirect to the page that shows the result (filter bs_store_payment_return_url, see result_url()).
 */
final class PaymentController {

	private const METHOD_PATTERN = '(?P<method>[a-z]+)';

	/** Query arguments a return address may carry. */
	private const RETURN_ARGS = array( 'id_cart', 'key', 'token', 'session_id' );

	/**
	 * Services, built on first use.
	 *
	 * @var OrderServices|null
	 */
	private ?OrderServices $built = null;

	/**
	 * Constructor.
	 *
	 * @param Closure $services fn(): OrderServices — built only when a payment endpoint is called.
	 */
	public function __construct( private readonly Closure $services ) {}

	/**
	 * Adds the routes.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the two routes.
	 */
	public function routes(): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			'/payment/webhook/' . self::METHOD_PATTERN,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'webhook' ),
				'permission_callback' => array( $this, 'method_enabled' ),
			)
		);
		register_rest_route(
			CartController::API_NAMESPACE,
			'/payment/return/' . self::METHOD_PATTERN,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'return_from_gateway' ),
				'permission_callback' => array( $this, 'method_enabled' ),
			)
		);
	}

	/**
	 * Only switched-on methods answer; who may call is decided by the gateway signature inside the method.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function method_enabled( WP_REST_Request $request ): bool {
		return $this->services()->payments->is_enabled( sanitize_key( (string) $request['method'] ) );
	}

	/**
	 * A gateway notification.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function webhook( WP_REST_Request $request ): WP_REST_Response {
		$method  = $this->services()->payments->method( sanitize_key( (string) $request['method'] ) );
		$headers = array();
		foreach ( $request->get_headers() as $name => $values ) {
			$headers[ str_replace( '_', '-', strtolower( (string) $name ) ) ] = is_array( $values ) ? (string) reset( $values ) : (string) $values;
		}
		$answer = null === $method ? array(
			'status'  => 404,
			'message' => 'unknown method',
		) : $method->handle_webhook( (string) $request->get_body(), $headers );

		return new WP_REST_Response( array( 'message' => $answer['message'] ), $answer['status'] );
	}

	/**
	 * The customer comes back from a gateway.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function return_from_gateway( WP_REST_Request $request ): WP_REST_Response {
		$method = $this->services()->payments->method( sanitize_key( (string) $request['method'] ) );
		$query  = array();
		foreach ( self::RETURN_ARGS as $arg ) {
			$value = $request->get_param( $arg );
			if ( is_scalar( $value ) ) {
				$query[ $arg ] = sanitize_text_field( (string) $value );
			}
		}
		$result   = null === $method ? PaymentResult::failed( array() ) : $method->handle_return( $query );
		$response = new WP_REST_Response( null, 302 );
		$url      = self::result_url( $result );
		/**
		 * Whether the address was already checked against an allow-list (the Store API's BS_API_RETURN_URLS, which may
		 * hold an app's deep link such as myshop://…); otherwise only this site's addresses are allowed.
		 *
		 * @param bool   $checked Whether it was checked, false by default.
		 * @param string $url     Address.
		 */
		$checked = true === apply_filters( 'bs_store_payment_return_checked', false, $url );
		$response->header( 'Location', $checked ? $url : wp_validate_redirect( $url, StoreLinks::current()->cart() ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Page that shows a payment result. Default: the order confirmation page (store page "order-confirmation" with
	 * id_order and key) for a placed order, the same page with status=pending while waiting, the cart with
	 * payment=failed otherwise. The checkout pages change it with the filter bs_store_payment_return_url.
	 *
	 * @param PaymentResult $result Result.
	 */
	private static function result_url( PaymentResult $result ): string {
		$links = StoreLinks::current();
		$url   = match ( $result->type ) {
			PaymentResult::PLACED  => add_query_arg(
				array(
					'id_order' => null === $result->order ? 0 : $result->order->id(),
					'key'      => null === $result->order ? '' : (string) $result->order->get( 'secure_key' ),
				),
				$links->page( 'order-confirmation' )
			),
			PaymentResult::PENDING => add_query_arg( 'status', 'pending', $links->page( 'order-confirmation' ) ),
			default                => add_query_arg( 'payment', 'failed', $links->cart() ),
		};

		return (string) apply_filters( 'bs_store_payment_return_url', $url, $result );
	}

	/**
	 * Order services of this request.
	 */
	private function services(): OrderServices {
		$this->built ??= ( $this->services )();

		return $this->built;
	}
}
