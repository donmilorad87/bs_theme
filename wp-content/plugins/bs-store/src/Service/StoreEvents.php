<?php
/**
 * Actions other plugins listen to for what a visitor does with a cart (BS Abandoned Carts uses them):
 * bs_store_cart_changed( Cart ) after every saved change of the lines, bs_store_checkout_step( Cart, string $step )
 * when a checkout step is shown (summary, login, address, shipping, payment) or a payment leaves for a gateway
 * (payment_started).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Cart;

/**
 * One place for the action names, so the callers stay one line each.
 */
final class StoreEvents {

	/** Step sent when the customer leaves for a payment gateway (Stripe, PayPal) and has not come back yet. */
	public const STEP_PAYMENT_STARTED = 'payment_started';

	/**
	 * A cart's lines changed (added, quantity, removed) and were saved.
	 *
	 * @param Cart             $cart  Cart.
	 * @param CartService|null $carts The cart service that made the change (its summary() describes this cart, also on
	 *                                a visitor's first add, before the browser has the cart cookie).
	 */
	public static function cart_changed( Cart $cart, ?CartService $carts = null ): void {
		if ( $cart->id() > 0 ) {
			/**
			 * A cart's lines changed and were saved.
			 *
			 * @param Cart             $cart  Cart.
			 * @param CartService|null $carts Service of the change.
			 */
			do_action( 'bs_store_cart_changed', $cart, $carts );
		}
	}

	/**
	 * A checkout step was reached.
	 *
	 * @param Cart|null $cart Cart (none: nothing is sent).
	 * @param string    $step CheckoutRules::STEPS or STEP_PAYMENT_STARTED.
	 */
	public static function checkout_step( ?Cart $cart, string $step ): void {
		if ( null !== $cart && $cart->id() > 0 && '' !== $step ) {
			/**
			 * A checkout step was shown, or a payment left for a gateway.
			 *
			 * @param Cart   $cart Cart.
			 * @param string $step summary, login, address, shipping, payment or payment_started.
			 */
			do_action( 'bs_store_checkout_step', $cart, $step );
		}
	}

	/**
	 * Sends the step of a checkout page view and gives the view back.
	 *
	 * @param Cart|null           $cart Cart.
	 * @param array<string,mixed> $view CheckoutPages::checkout() view.
	 * @return array<string,mixed>
	 */
	public static function checkout_view( ?Cart $cart, array $view ): array {
		self::checkout_step( $cart, (string) ( $view['step'] ?? '' ) );

		return $view;
	}
}
