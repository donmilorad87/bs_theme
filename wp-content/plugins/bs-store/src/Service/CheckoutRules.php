<?php
/**
 * Decisions of the checkout and the customer pages: which step is done, what stops an order, guests, ownership.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Pure functions (no database, no WordPress state), so every rule is tested on its own.
 *
 * Facts of a cart (CheckoutService::facts()): has_items, stock_errors (count), below_minimum, has_customer,
 * addresses_ok, is_virtual, carrier_ok, tos_required; place_refusal() also reads tos_accepted.
 */
final class CheckoutRules {

	public const STEP_SUMMARY  = 'summary';
	public const STEP_LOGIN    = 'login';
	public const STEP_ADDRESS  = 'address';
	public const STEP_SHIPPING = 'shipping';
	public const STEP_PAYMENT  = 'payment';

	/** thirty bees' five steps, in order; the one-page checkout shows the same sections on one page. */
	public const STEPS = array( self::STEP_SUMMARY, self::STEP_LOGIN, self::STEP_ADDRESS, self::STEP_SHIPPING, self::STEP_PAYMENT );

	/** BS_ORDER_PROCESS_TYPE value of the one-page checkout. */
	public const ONE_PAGE = '1';

	public const GUEST_CREATE  = 'create';
	public const GUEST_REUSE   = 'reuse';
	public const GUEST_SIGN_IN = 'sign_in';

	/**
	 * Which steps are complete. The payment step is never complete: placing the order ends the checkout.
	 *
	 * @param array<string,mixed> $facts Facts of the cart.
	 * @return array<string,bool>
	 */
	public static function completed( array $facts ): array {
		return array(
			self::STEP_SUMMARY  => ! empty( $facts['has_items'] ) && empty( $facts['stock_errors'] ) && empty( $facts['below_minimum'] ),
			self::STEP_LOGIN    => ! empty( $facts['has_customer'] ),
			self::STEP_ADDRESS  => ! empty( $facts['addresses_ok'] ),
			self::STEP_SHIPPING => ! empty( $facts['is_virtual'] ) || ! empty( $facts['carrier_ok'] ),
			self::STEP_PAYMENT  => false,
		);
	}

	/**
	 * Whether a step may be shown with its form: every step before it is complete.
	 *
	 * @param string            $step Step.
	 * @param array<string,bool> $done completed().
	 */
	public static function available( string $step, array $done ): bool {
		foreach ( self::STEPS as $key ) {
			if ( $key === $step ) {
				return true;
			}
			if ( empty( $done[ $key ] ) ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * Step to show: the one asked for when it is available, else the first one not complete.
	 *
	 * @param string             $asked Step named in the address ('' for none).
	 * @param array<string,bool> $done  completed().
	 */
	public static function current_step( string $asked, array $done ): string {
		if ( in_array( $asked, self::STEPS, true ) && self::available( $asked, $done ) ) {
			return $asked;
		}
		foreach ( self::STEPS as $key ) {
			if ( empty( $done[ $key ] ) ) {
				return $key;
			}
		}

		return self::STEP_PAYMENT;
	}

	/**
	 * Why the order cannot be placed now, '' when it can. Checked again on the server when "Place order" is pressed.
	 *
	 * @param array<string,mixed> $facts Facts of the cart, with tos_accepted.
	 * @return string One of empty, stock, minimum, customer, address, carrier, tos; '' for none.
	 */
	public static function place_refusal( array $facts ): string {
		return match ( true ) {
			empty( $facts['has_items'] )                                   => 'empty',
			! empty( $facts['stock_errors'] )                              => 'stock',
			! empty( $facts['below_minimum'] )                             => 'minimum',
			empty( $facts['has_customer'] )                                => 'customer',
			empty( $facts['addresses_ok'] )                                => 'address',
			empty( $facts['is_virtual'] ) && empty( $facts['carrier_ok'] ) => 'carrier',
			! empty( $facts['tos_required'] ) && empty( $facts['tos_accepted'] ) => 'tos',
			default                                                        => '',
		};
	}

	/**
	 * Whether the products of the cart (without tax, before discounts, as thirty bees counts it) are below the minimum.
	 *
	 * @param float $products_excl Products total without tax.
	 * @param float $minimum       BS_PURCHASE_MINIMUM; 0 or less for none.
	 */
	public static function below_minimum( float $products_excl, float $minimum ): bool {
		return $minimum > 0 && $products_excl < $minimum;
	}

	/**
	 * What to do with the email a guest typed. Customers are WordPress users, and one email is one user:
	 * nobody known → a new guest user; a guest who ordered before (never logged in) → the same guest again;
	 * anybody else (a registered customer, or a WordPress user who is not a customer) → they must sign in.
	 *
	 * @param bool      $email_has_user Whether a WordPress user has this email.
	 * @param bool|null $user_is_guest  Whether that user's customer is a guest; null when the user is not a customer.
	 */
	public static function guest_action( bool $email_has_user, ?bool $user_is_guest ): string {
		if ( ! $email_has_user ) {
			return self::GUEST_CREATE;
		}

		return true === $user_is_guest ? self::GUEST_REUSE : self::GUEST_SIGN_IN;
	}

	/**
	 * Whether a row (order, address, return, credit slip) belongs to the customer asking for it.
	 *
	 * @param int $id_customer  Customer asking; 0 for nobody.
	 * @param int $row_customer id_customer of the row.
	 * @param int $deleted      deleted flag of the row (0 when the table has none).
	 */
	public static function owns( int $id_customer, int $row_customer, int $deleted = 0 ): bool {
		return $id_customer > 0 && $row_customer === $id_customer && 0 === $deleted;
	}

	/**
	 * Whether an address lacks the phone the shop asks for (BS_ONE_PHONE_AT_LEAST: one of the two numbers).
	 *
	 * @param bool   $required Setting.
	 * @param string $phone    Phone.
	 * @param string $mobile   Mobile phone.
	 */
	public static function phone_missing( bool $required, string $phone, string $mobile ): bool {
		return $required && '' === trim( $phone ) && '' === trim( $mobile );
	}

	/**
	 * Message for the customer of a place_refusal() code.
	 *
	 * @param string $code    Code.
	 * @param string $minimum Minimum purchase, formatted.
	 */
	public static function refusal_message( string $code, string $minimum = '' ): string {
		return match ( $code ) {
			'empty'    => __( 'Your cart is empty.', 'bs-store' ),
			'stock'    => __( 'Some products in your cart cannot be ordered. Please check your cart.', 'bs-store' ),
			/* translators: %s: minimum order amount. */
			'minimum'  => sprintf( __( 'The minimum order is %s without tax. Please add more products.', 'bs-store' ), $minimum ),
			'customer' => __( 'Please sign in or enter your details first.', 'bs-store' ),
			'address'  => __( 'Please choose your delivery and invoice addresses.', 'bs-store' ),
			'carrier'  => __( 'Please choose a delivery method.', 'bs-store' ),
			'tos'      => __( 'Please accept the terms of service.', 'bs-store' ),
			default    => '',
		};
	}

	/**
	 * Message for a field error of a model rule.
	 *
	 * @param string $code required | too_long | invalid.
	 */
	public static function field_message( string $code ): string {
		return match ( $code ) {
			'required' => __( 'Please fill in this field.', 'bs-store' ),
			'too_long' => __( 'This is too long.', 'bs-store' ),
			default    => __( 'Please check this value.', 'bs-store' ),
		};
	}
}
