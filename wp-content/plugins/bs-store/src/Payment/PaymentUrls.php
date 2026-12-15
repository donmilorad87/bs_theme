<?php
/**
 * Addresses the payment methods send the customer and the gateways to.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment;

/**
 * Value object built once per request (Service\OrderServices).
 */
final class PaymentUrls {

	/**
	 * Constructor.
	 *
	 * @param string $api_base Address of the store's public REST API, ending with a slash.
	 * @param string $cart     Cart page: where a customer who cancels at the gateway goes back to.
	 */
	public function __construct(
		private readonly string $api_base,
		private readonly string $cart
	) {}

	/**
	 * Where the gateway sends the customer back to.
	 *
	 * @param string               $method Method id.
	 * @param array<string,string> $args   Query arguments.
	 */
	public function return_url( string $method, array $args ): string {
		return $this->api_base . 'payment/return/' . $method . ( array() === $args ? '' : '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 ) );
	}

	/**
	 * Address the gateway posts its notifications to (enter it in the gateway's dashboard).
	 *
	 * @param string $method Method id.
	 */
	public function webhook_url( string $method ): string {
		return $this->api_base . 'payment/webhook/' . $method;
	}

	/**
	 * Where a customer who cancels the payment goes back to.
	 */
	public function cancel_url(): string {
		return $this->cart;
	}
}
