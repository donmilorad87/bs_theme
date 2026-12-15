<?php
/**
 * Outcome of starting a payment or of the customer's return from a gateway.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment;

use BlazingSun\Store\Model\Order;

/**
 * Value object. PLACED: the order exists (show it with its instructions). REDIRECT: send the customer to $url.
 * PENDING: the gateway has not confirmed the payment yet (show "we are waiting for the payment"). FAILED: show $errors.
 */
final class PaymentResult {

	public const PLACED   = 'placed';
	public const REDIRECT = 'redirect';
	public const PENDING  = 'pending';
	public const FAILED   = 'failed';

	/**
	 * Constructor.
	 *
	 * @param string                                             $type         One of the constants.
	 * @param Order|null                                         $order        Order, for PLACED.
	 * @param string                                             $url          Gateway address, for REDIRECT.
	 * @param array{text:string,details:array<string,string>}|null $instructions What the customer must do to pay, for PLACED.
	 * @param string[]                                           $errors       Messages for the customer, for FAILED.
	 */
	private function __construct(
		public readonly string $type,
		public readonly ?Order $order = null,
		public readonly string $url = '',
		public readonly ?array $instructions = null,
		public readonly array $errors = array()
	) {}

	/**
	 * The order was placed.
	 *
	 * @param Order                                              $order        Order.
	 * @param array{text:string,details:array<string,string>}|null $instructions What the customer must do to pay.
	 */
	public static function placed( Order $order, ?array $instructions = null ): self {
		return new self( self::PLACED, $order, '', $instructions );
	}

	/**
	 * Send the customer to the gateway.
	 *
	 * @param string $url Address.
	 */
	public static function redirect( string $url ): self {
		return new self( self::REDIRECT, null, $url );
	}

	/**
	 * Waiting for the gateway's confirmation.
	 */
	public static function pending(): self {
		return new self( self::PENDING );
	}

	/**
	 * It did not work.
	 *
	 * @param string[] $errors Messages for the customer.
	 */
	public static function failed( array $errors ): self {
		return new self( self::FAILED, null, '', null, $errors );
	}
}
