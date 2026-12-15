<?php
/**
 * Contract of a payment method of the store.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Payment;

use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Order;

/**
 * Payment methods are part of the store (not modules). Each one is listed in Service\OrderServices; its settings are
 * BS_PAYMENT_<ID>_<FIELD> rows of the configuration table and its on/off switch is BS_PAYMENT_<ID>_ACTIVE.
 *
 * $totals is what Service\OrderService::totals_for() returns for the cart.
 */
interface PaymentMethodInterface {

	/**
	 * Identifier: lower-case letters only (it names the settings and the webhook address).
	 */
	public function id(): string;

	/**
	 * Name shown to the customer and stored on the order.
	 */
	public function title(): string;

	/**
	 * One sentence for the customer at checkout.
	 */
	public function description(): string;

	/**
	 * Settings of the method: key => label, type (text, textarea, number, switch, secret, carriers), help.
	 * A secret is never printed back into the form.
	 *
	 * @return array<string,array{label:string,type:string,help?:string}>
	 */
	public function settings_fields(): array;

	/**
	 * Whether the method can pay for this cart (on top of the switch and the restrictions, which PaymentService checks).
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Cart totals.
	 */
	public function is_available( Cart $cart, array $totals ): bool;

	/**
	 * The customer chose this method and pressed "Pay": either the order is placed now (with instructions to show),
	 * or the customer must be sent to the gateway.
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $totals Cart totals.
	 */
	public function start( Cart $cart, array $totals ): PaymentResult;

	/**
	 * The customer came back from the gateway. Never marks anything paid on its own word alone.
	 *
	 * @param array<string,string> $query Query arguments of the return address (sanitised).
	 */
	public function handle_return( array $query ): PaymentResult;

	/**
	 * A notification from the gateway. Authenticated by the gateway's signature only.
	 *
	 * @param string               $raw_body Request body, unchanged.
	 * @param array<string,string> $headers  Request headers, names in lower case with dashes.
	 * @return array{status:int,message:string} HTTP status to answer with and a short reason.
	 */
	public function handle_webhook( string $raw_body, array $headers ): array;

	/**
	 * What the customer must do to pay (bank details, "pay the courier"), for the confirmation page and the emails.
	 *
	 * @param Order $order Order.
	 * @return array{text:string,details:array<string,string>}
	 */
	public function instructions( Order $order ): array;
}
