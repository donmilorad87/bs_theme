<?php
/**
 * What every payment method shares: its settings, placing the order, answering the customer's return.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment\Methods;

use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Payment\PaymentMethodInterface;
use BlazingSun\Store\Payment\PaymentResult;
use BlazingSun\Store\Payment\PaymentUrls;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\OrderService;
use RuntimeException;

/**
 * Base of the built-in methods.
 */
abstract class AbstractMethod implements PaymentMethodInterface {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 * @param OrderService  $orders Places the orders.
	 * @param PaymentUrls   $urls   Return, cancel and webhook addresses.
	 */
	public function __construct(
		protected readonly Configuration $config,
		protected readonly OrderService $orders,
		protected readonly PaymentUrls $urls
	) {}

	/**
	 * Configuration name of a setting of a method.
	 *
	 * @param string $method Method id.
	 * @param string $key    Setting key.
	 */
	public static function setting_name( string $method, string $key ): string {
		return 'BS_PAYMENT_' . strtoupper( $method ) . '_' . strtoupper( $key );
	}

	/**
	 * Settings shown on every method: none by default.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array {
		return array();
	}

	/**
	 * Methods without a gateway have no return address.
	 *
	 * @param array<string,string> $query Query arguments.
	 */
	public function handle_return( array $query ): PaymentResult {
		return PaymentResult::failed( array( __( 'This payment method does not send you back from another site.', 'bs-store' ) ) );
	}

	/**
	 * Methods without a gateway take no notifications.
	 *
	 * @param string               $raw_body Body.
	 * @param array<string,string> $headers  Headers.
	 * @return array{status:int,message:string}
	 */
	public function handle_webhook( string $raw_body, array $headers ): array {
		return array(
			'status'  => 404,
			'message' => 'This payment method takes no notifications.',
		);
	}

	/**
	 * Nothing to do for the customer by default.
	 *
	 * @param Order $order Order.
	 * @return array{text:string,details:array<string,string>}
	 */
	public function instructions( Order $order ): array {
		return array(
			'text'    => '',
			'details' => array(),
		);
	}

	/**
	 * A setting of this method.
	 *
	 * @param string $key      Setting key.
	 * @param string $fallback Value when it was never saved.
	 */
	protected function setting( string $key, string $fallback = '' ): string {
		return (string) $this->config->get( self::setting_name( $this->id(), $key ), $fallback );
	}

	/**
	 * Order status named by a BS_OS_* setting.
	 *
	 * @param string $name     Setting.
	 * @param int    $fallback thirty bees' id.
	 */
	protected function state( string $name, int $fallback ): int {
		return (int) $this->config->get( $name, (string) $fallback );
	}

	/**
	 * Places the order now (methods paid later: cash on delivery, bank wire, pay at the store).
	 *
	 * @param Cart                $cart   Cart.
	 * @param int                 $state  Order status.
	 * @param float               $amount Amount the order is placed for.
	 * @param array<string,mixed> $extra  OrderService extras.
	 */
	protected function place( Cart $cart, int $state, float $amount, array $extra = array() ): PaymentResult {
		try {
			$order = $this->orders->create_from_cart( $cart, $this->title(), $state, $amount, $extra + array( 'module' => $this->id() ) );
		} catch ( RuntimeException $e ) {
			return PaymentResult::failed( array( $e->getMessage() ) );
		}

		return PaymentResult::placed( $order, $this->instructions( $order ) );
	}

	/**
	 * Records a payment a gateway confirmed: creates the paid order once, however often the gateway repeats itself.
	 *
	 * @param int    $id_cart        Cart named in the payment.
	 * @param float  $amount         Amount paid.
	 * @param string $currency       ISO code of the amount.
	 * @param string $transaction_id Gateway's payment id.
	 * @return array{status:int,message:string}
	 */
	protected function record_payment( int $id_cart, float $amount, string $currency, string $transaction_id ): array {
		$cart = $id_cart > 0 ? Cart::find( $id_cart ) : null;
		if ( null === $cart ) {
			self::log( $this->id() . ': payment ' . $transaction_id . ' names unknown cart ' . $id_cart . '.' );
			return self::answer( 200, 'unknown cart' );
		}
		if ( null !== $this->orders->find_by_cart( $id_cart ) ) {
			return self::answer( 200, 'already recorded' );
		}
		if ( strtoupper( $currency ) !== $this->currency()['iso'] ) {
			// The amounts cannot be compared: the order is placed with nothing counted as paid, which puts it in the payment error status.
			self::log( $this->id() . ': payment ' . $transaction_id . ' is in ' . $currency . ', the store sells in ' . $this->currency()['iso'] . '.' );
			$amount = 0.0;
		}
		try {
			$this->orders->create_from_cart(
				$cart,
				$this->title(),
				$this->state( 'BS_OS_PAYMENT', 1 ),
				$amount,
				array(
					'module'         => $this->id(),
					'transaction_id' => $transaction_id,
					'force'          => true,
				)
			);
		} catch ( RuntimeException $e ) {
			if ( null !== $this->orders->find_by_cart( $id_cart ) ) {
				return self::answer( 200, 'already recorded' );
			}
			self::log( $this->id() . ': payment ' . $transaction_id . ' for cart ' . $id_cart . ' could not become an order: ' . $e->getMessage() );
			return self::answer( 500, 'not recorded' );
		}

		return self::answer( 200, 'order created' );
	}

	/**
	 * The customer came back from the gateway: shows the order when the payment was recorded, else "waiting".
	 * The cart key in the address proves it is the customer's cart.
	 *
	 * @param array<string,string> $query Query arguments: id_cart, key.
	 */
	protected function returned( array $query ): PaymentResult {
		$cart = Cart::find( absint( $query['id_cart'] ?? 0 ) );
		if ( null === $cart || ! CartRules::key_matches( (string) $cart->get( 'secure_key' ), (string) ( $query['key'] ?? '' ) ) ) {
			return PaymentResult::failed( array( __( 'This payment cannot be found.', 'bs-store' ) ) );
		}
		$order = $this->orders->find_by_cart( $cart->id() );

		return null === $order ? PaymentResult::pending() : PaymentResult::placed( $order, $this->instructions( $order ) );
	}

	/**
	 * Arguments of the return address for a cart.
	 *
	 * @param Cart $cart Cart.
	 * @return array<string,string>
	 */
	protected static function return_args( Cart $cart ): array {
		return array(
			'id_cart' => (string) $cart->id(),
			'key'     => (string) $cart->get( 'secure_key' ),
		);
	}

	/**
	 * ISO code and decimals of the currency orders are placed in.
	 *
	 * @return array{iso:string,precision:int}
	 */
	protected function currency(): array {
		$currency = Currency::find( (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) );

		return array(
			'iso'       => null === $currency ? '' : strtoupper( (string) $currency->get( 'iso_code' ) ),
			'precision' => null === $currency || 1 !== (int) $currency->get( 'decimals' ) ? 0 : (int) $currency->get( 'decimal_places' ),
		);
	}

	/**
	 * Order total written with its currency.
	 *
	 * @param Order $order Order.
	 */
	protected static function total( Order $order ): string {
		return OrderPresenter::money( (float) $order->get( 'total_paid_tax_incl' ), (int) $order->get( 'id_currency' ) );
	}

	/**
	 * Sends a request to a gateway.
	 *
	 * @param string              $url  Address.
	 * @param array<string,mixed> $args wp_remote_request arguments.
	 * @return array{code:int,body:array<string,mixed>} code 0 when the gateway could not be reached.
	 */
	protected function http( string $url, array $args ): array {
		$response = wp_remote_request( $url, $args + array( 'timeout' => 20 ) );
		if ( is_wp_error( $response ) ) {
			// Only the address and the error: never the request, it carries the keys.
			self::log( $this->id() . ': ' . $url . ' could not be reached: ' . $response->get_error_message() );
			return array(
				'code' => 0,
				'body' => array(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 ) {
			self::log( $this->id() . ': ' . $url . ' answered ' . $code . '.' );
		}

		return array(
			'code' => $code,
			'body' => is_array( $body ) ? $body : array(),
		);
	}

	/**
	 * Answer to a webhook.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Reason.
	 * @return array{status:int,message:string}
	 */
	protected static function answer( int $status, string $message ): array {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What happened.
	 */
	protected static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- payment problems must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
