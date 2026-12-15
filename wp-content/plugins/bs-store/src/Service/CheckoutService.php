<?php
/**
 * The checkout of the visitor's cart: who orders (customer or guest), addresses, delivery and options, placing the order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Message;
use BlazingSun\Store\Payment\PaymentResult;
use Closure;
use WP_User;

/**
 * One instance per request, for the cart of the request (CartService). Everything price-related is read from the
 * server-side cart; the browser only sends choices (ids, texts), each checked here or in CartService.
 *
 * Guests: a guest is a WordPress user with a random password whose customer has is_guest = 1 (customers are WordPress
 * users). The guest is never logged in; the cart cookie carries the guest's cart (CartService), and the guest can claim
 * the account later with the theme's "forgot password" page, after which the first login turns the guest into a
 * customer (CheckoutController::claim_guest()). Methods that change something return errors as field => message.
 */
final class CheckoutService {

	/**
	 * Discounts of the cart, worked out once.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private ?array $discounts = null;

	/**
	 * Constructor.
	 *
	 * @param Configuration  $config    Store settings.
	 * @param CartService    $carts     Cart of the request.
	 * @param AccountService $accounts  Addresses and ownership.
	 * @param Closure        $discounts_of fn( Cart ): array — the cart's discounts (filter bs_store_cart_discounts).
	 * @param int            $user_id   Logged-in WordPress user, 0 for a visitor.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly CartService $carts,
		private readonly AccountService $accounts,
		private readonly Closure $discounts_of,
		private readonly int $user_id
	) {}

	/**
	 * Cart service of the request.
	 */
	public function carts(): CartService {
		return $this->carts;
	}

	/**
	 * Cart of the request, null when the visitor has none.
	 */
	public function cart(): ?Cart {
		return $this->carts->current();
	}

	/**
	 * Who orders: the logged-in user's customer, or the guest the cart was given to; null for nobody yet.
	 */
	public function customer(): ?Customer {
		if ( $this->user_id > 0 ) {
			$customer = Customer::find_by_user( $this->user_id );

			return null !== $customer && 0 === (int) $customer->get( 'deleted' ) ? $customer : null;
		}
		$cart     = $this->cart();
		$customer = null === $cart || (int) $cart->get( 'id_customer' ) <= 0 ? null : Customer::find( (int) $cart->get( 'id_customer' ) );

		return null !== $customer && 1 === (int) $customer->get( 'is_guest' ) && 0 === (int) $customer->get( 'deleted' ) ? $customer : null;
	}

	/**
	 * Whether the one ordering is a guest.
	 */
	public function is_guest(): bool {
		return 0 === $this->user_id && null !== $this->customer();
	}

	/**
	 * Discounts (vouchers) of the cart.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function discounts(): array {
		$cart = $this->cart();
		if ( null === $cart ) {
			return array();
		}
		$this->discounts ??= ( $this->discounts_of )( $cart );

		return $this->discounts;
	}

	/**
	 * Minimum purchase without tax (BS_PURCHASE_MINIMUM), 0 for none.
	 */
	public function minimum(): float {
		return max( 0.0, (float) str_replace( ',', '.', (string) $this->config->get( 'BS_PURCHASE_MINIMUM', '0' ) ) );
	}

	/**
	 * Facts of the cart for CheckoutRules, read again from the database on every call.
	 *
	 * @param bool $tos_accepted Whether the terms box was ticked (for placing the order).
	 * @return array<string,mixed>
	 */
	public function facts( bool $tos_accepted = false ): array {
		$cart     = $this->cart();
		$customer = $this->customer();
		$totals   = $this->carts->totals( $this->discounts() );
		$owner    = null === $customer ? 0 : $customer->id();

		return array(
			'has_items'     => null !== $cart && array() !== $this->carts->lines(),
			'stock_errors'  => count( $this->carts->check_quantities() ),
			'below_minimum' => CheckoutRules::below_minimum( (float) $totals['products_excl'], $this->minimum() ),
			'has_customer'  => null !== $cart && $owner > 0 && (int) $cart->get( 'id_customer' ) === $owner,
			'addresses_ok'  => null !== $cart && null !== $this->accounts->address( $owner, (int) $cart->get( 'id_address_delivery' ) ) && null !== $this->accounts->address( $owner, (int) $cart->get( 'id_address_invoice' ) ),
			'is_virtual'    => (bool) $totals['is_virtual'],
			'carrier_ok'    => null !== $cart && (int) $totals['id_carrier'] > 0 && (int) $totals['id_carrier'] === (int) $cart->get( 'id_carrier' ),
			'tos_required'  => '1' === $this->config->get( 'BS_CONDITIONS', '1' ),
			'tos_accepted'  => $tos_accepted,
		);
	}

	/**
	 * Continues as a guest: finds or creates the guest customer of the email and gives it the cart.
	 *
	 * @param array<string,mixed> $input email, firstname, lastname, newsletter, optin.
	 * @return array<string,string>
	 */
	public function start_guest( array $input ): array {
		$cart   = $this->cart();
		$email  = sanitize_email( (string) ( $input['email'] ?? '' ) );
		$errors = array();
		if ( $this->user_id > 0 || '1' !== $this->config->get( 'BS_GUEST_CHECKOUT_ENABLED', '0' ) ) {
			return array( 'email' => __( 'Ordering without an account is not possible here.', 'bs-store' ) );
		}
		if ( null === $cart ) {
			return array( 'email' => CheckoutRules::refusal_message( 'empty' ) );
		}
		if ( ! is_email( $email ) ) {
			$errors['email'] = __( 'Please enter a valid email address.', 'bs-store' );
		}
		$names   = new Customer(
			array(
				'firstname' => (string) ( $input['firstname'] ?? '' ),
				'lastname'  => (string) ( $input['lastname'] ?? '' ),
				'email'     => $email,
			)
		);
		$errors += array_map( array( CheckoutRules::class, 'field_message' ), array_intersect_key( $names->validate(), array_flip( array( 'firstname', 'lastname' ) ) ) );
		if ( '' === trim( (string) $names->get( 'lastname' ) ) ) {
			$errors['lastname'] = CheckoutRules::field_message( 'required' );
		}
		if ( array() !== $errors ) {
			return $errors;
		}
		$offers   = AccountService::offers( $this->config );
		$customer = $this->guest_customer( $names, $offers['newsletter'] && ! empty( $input['newsletter'] ), $offers['optin'] && ! empty( $input['optin'] ), $errors );
		if ( null === $customer ) {
			return $errors;
		}
		$cart->set( 'id_customer', $customer->id() );
		$cart->set( 'id_address_delivery', 0 );
		$cart->set( 'id_address_invoice', 0 );

		return $cart->save() ? array() : array( 'email' => __( 'Your cart could not be saved. Please try again.', 'bs-store' ) );
	}

	/**
	 * Saves the address form(s) of the checkout and puts them on the cart. A guest changes the addresses already on
	 * the cart; a customer adds new ones (saved addresses are chosen with choose_addresses()).
	 *
	 * @param array<string,mixed> $input delivery (fields), invoice (fields), same_address.
	 * @return array<string,string> Field keys are prefixed: delivery_postcode, invoice_city, …
	 */
	public function save_address_forms( array $input ): array {
		$customer = $this->customer();
		$cart     = $this->cart();
		if ( null === $customer || null === $cart || (int) $cart->get( 'id_customer' ) !== $customer->id() ) {
			return array( 'address' => CheckoutRules::refusal_message( 'customer' ) );
		}
		$guest    = $this->is_guest();
		$delivery = $this->accounts->save_address( $customer->id(), $guest ? (int) $cart->get( 'id_address_delivery' ) : 0, self::fields( $input, 'delivery' ) );
		$errors   = self::prefixed( 'delivery_', $delivery['errors'] );
		$invoice  = $delivery;
		if ( empty( $input['same_address'] ) ) {
			$current = (int) $cart->get( 'id_address_invoice' );
			$reuse   = $guest && $current !== (int) $cart->get( 'id_address_delivery' ) ? $current : 0;
			$invoice = $this->accounts->save_address( $customer->id(), $reuse, self::fields( $input, 'invoice' ) );
			$errors += self::prefixed( 'invoice_', $invoice['errors'] );
		}
		if ( array() !== $errors || null === $delivery['address'] || null === $invoice['address'] ) {
			return $errors;
		}

		return self::listed( 'address', $this->carts->set_addresses( $delivery['address']->id(), $invoice['address']->id() ) );
	}

	/**
	 * Puts two saved addresses of the logged-in customer on the cart.
	 *
	 * @param int $id_delivery Delivery address.
	 * @param int $id_invoice  Invoice address, 0 = the delivery address.
	 * @return array<string,string>
	 */
	public function choose_addresses( int $id_delivery, int $id_invoice ): array {
		$customer   = $this->customer();
		$id_invoice = $id_invoice > 0 ? $id_invoice : $id_delivery;
		$owner      = null === $customer || $this->is_guest() ? 0 : $customer->id();
		if ( null === $this->accounts->address( $owner, $id_delivery ) || null === $this->accounts->address( $owner, $id_invoice ) ) {
			return array( 'address' => __( 'This address cannot be used.', 'bs-store' ) );
		}

		return self::listed( 'address', $this->carts->set_addresses( $id_delivery, $id_invoice ) );
	}

	/**
	 * Saves the delivery step: carrier, gift wrapping and message, recyclable packaging (each only when offered).
	 *
	 * @param array<string,mixed> $input id_carrier, gift, gift_message, recyclable, allow_seperated_package.
	 * @return array<string,string>
	 */
	public function save_shipping( array $input ): array {
		$cart = $this->cart();
		if ( null === $cart || ! CheckoutRules::available( CheckoutRules::STEP_SHIPPING, CheckoutRules::completed( $this->facts() ) ) ) {
			return array( 'id_carrier' => CheckoutRules::refusal_message( 'address' ) );
		}
		$errors = array();
		if ( ! $this->carts->totals( $this->discounts() )['is_virtual'] ) {
			$errors = self::listed( 'id_carrier', $this->carts->set_carrier( absint( $input['id_carrier'] ?? 0 ) ) );
		}
		$gift = '1' === $this->config->get( 'BS_GIFT_WRAPPING', '0' ) && ! empty( $input['gift'] );
		$cart->set( 'gift', $gift ? 1 : 0 );
		$cart->set( 'gift_message', $gift ? mb_substr( sanitize_textarea_field( (string) ( $input['gift_message'] ?? '' ) ), 0, 255 ) : '' );
		$cart->set( 'recyclable', '1' === $this->config->get( 'BS_RECYCLABLE_PACK', '0' ) && ! empty( $input['recyclable'] ) ? 1 : 0 );
		$cart->set( 'allow_seperated_package', '1' === $this->config->get( 'BS_SHIP_WHEN_AVAILABLE', '0' ) && ! empty( $input['allow_seperated_package'] ) ? 1 : 0 );
		if ( ! $cart->save() ) {
			$errors['gift'] = __( 'Your choices could not be saved. Please try again.', 'bs-store' );
		}

		return $errors;
	}

	/**
	 * The customer's note to the shop kept on the cart (copied to the order when it is placed), '' for none.
	 */
	public function note(): string {
		$message = $this->note_row();

		return null === $message ? '' : (string) $message->get( 'message' );
	}

	/**
	 * Checks everything again and starts the payment with the chosen method.
	 *
	 * @param OrderServices $services Order services.
	 * @param string        $method   Payment method id.
	 * @param bool          $tos      Whether the terms box was ticked.
	 * @param string        $note     Customer's note to the shop.
	 * @return array{errors:array<string,string>,result:PaymentResult|null}
	 */
	public function place( OrderServices $services, string $method, bool $tos, string $note ): array {
		$code = CheckoutRules::place_refusal( $this->facts( $tos ) );
		$cart = $this->cart();
		if ( '' !== $code || null === $cart ) {
			$minimum = null === $cart ? '' : OrderPresenter::money( $this->minimum(), (int) $cart->get( 'id_currency' ) );
			return self::outcome( array( 'tos' === $code ? 'tos' : 'order' => CheckoutRules::refusal_message( '' === $code ? 'empty' : $code, $minimum ) ) );
		}
		$this->save_note( $cart, $note );
		$result = $services->payments->start( $method, $cart, $services->orders->totals_for( $cart ) );
		if ( PaymentResult::FAILED === $result->type ) {
			return self::outcome( array( 'payment_method' => implode( ' ', array_map( 'strval', $result->errors ) ) ) );
		}

		return array(
			'errors' => array(),
			'result' => $result,
		);
	}

	/**
	 * Finds the guest customer of an email, or creates it with its WordPress user (no email is sent: the guest claims
	 * the account through "forgot password").
	 *
	 * @param Customer             $names      Name and email typed.
	 * @param bool                 $newsletter Newsletter wanted.
	 * @param bool                 $optin      Partner offers wanted.
	 * @param array<string,string> $errors     Errors, filled on refusal.
	 */
	private function guest_customer( Customer $names, bool $newsletter, bool $optin, array &$errors ): ?Customer {
		$email    = (string) $names->get( 'email' );
		$owner    = get_user_by( 'email', $email );
		$existing = $owner instanceof WP_User ? Customer::find_by_user( $owner->ID ) : null;
		$action   = CheckoutRules::guest_action( $owner instanceof WP_User, null === $existing || 1 === (int) $existing->get( 'deleted' ) ? null : 1 === (int) $existing->get( 'is_guest' ) );
		if ( CheckoutRules::GUEST_SIGN_IN === $action ) {
			$errors['email'] = __( 'An account already uses this email address. Please sign in (use "Forgot password" if you never chose one).', 'bs-store' );
			return null;
		}
		if ( CheckoutRules::GUEST_REUSE === $action ) {
			return $existing;
		}
		$customer = $this->create_guest( $names, $newsletter, $optin );
		if ( null === $customer ) {
			$errors['email'] = __( 'Your details could not be saved. Please try again.', 'bs-store' );
		}

		return $customer;
	}

	/**
	 * Creates a guest: WordPress user (random password, subscriber) and customer in the guest group.
	 *
	 * @param Customer $names      Name and email.
	 * @param bool     $newsletter Newsletter wanted.
	 * @param bool     $optin      Partner offers wanted.
	 */
	private function create_guest( Customer $names, bool $newsletter, bool $optin ): ?Customer {
		$email   = (string) $names->get( 'email' );
		$login   = username_exists( $email ) ? 'guest-' . strtolower( wp_generate_password( 12, false, false ) ) : $email;
		$user_id = wp_insert_user(
			array(
				'user_login' => $login,
				'user_email' => $email,
				'user_pass'  => wp_generate_password( 32, true, true ),
				'role'       => 'subscriber',
				'first_name' => (string) $names->get( 'firstname' ),
				'last_name'  => (string) $names->get( 'lastname' ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			self::log( 'Creating the guest user for ' . $email . ' failed: ' . $user_id->get_error_message() );
			return null;
		}
		$group    = (int) $this->config->get( 'BS_GUEST_GROUP', '2' );
		$customer = new Customer(
			array(
				'id_user'          => $user_id,
				'firstname'        => (string) $names->get( 'firstname' ),
				'lastname'         => (string) $names->get( 'lastname' ),
				'email'            => $email,
				'is_guest'         => 1,
				'id_default_group' => $group,
				'newsletter'       => $newsletter ? 1 : 0,
				'optin'            => $optin ? 1 : 0,
			)
		);
		if ( ! $customer->save() ) {
			self::log( 'Creating the guest customer for user ' . $user_id . ' failed: ' . implode( ', ', array_keys( $customer->validate() ) ) );
			return null;
		}
		Association::replace( 'customer_group', 'id_customer', $customer->id(), 'id_group', array( $group ) );

		return $customer;
	}

	/**
	 * Keeps the customer's note on the cart: OrderService copies it into the order's messages when the order is placed.
	 *
	 * @param Cart   $cart Cart.
	 * @param string $note Note, plain text.
	 */
	private function save_note( Cart $cart, string $note ): void {
		$note    = mb_substr( trim( sanitize_textarea_field( $note ) ), 0, 255 );
		$message = $this->note_row() ?? new Message(
			array(
				'id_cart'     => $cart->id(),
				'id_customer' => (int) $cart->get( 'id_customer' ),
				'private'     => 0,
			)
		);
		if ( '' === $note ) {
			if ( $message->id() > 0 ) {
				$message->delete();
			}
			return;
		}
		$message->set( 'message', $note );
		if ( ! $message->save() ) {
			self::log( 'Saving the order note of cart ' . $cart->id() . ' failed.' );
		}
	}

	/**
	 * Note row of the cart (a message with no order yet).
	 */
	private function note_row(): ?Message {
		$cart = $this->cart();
		if ( null === $cart ) {
			return null;
		}

		return Message::paginate(
			array(
				'where' => array(
					'id_cart'  => $cart->id(),
					'id_order' => 0,
				),
			)
		)['rows'][0] ?? null;
	}

	/**
	 * Fields of one address form.
	 *
	 * @param array<string,mixed> $input Form.
	 * @param string              $key   delivery | invoice.
	 * @return array<string,mixed>
	 */
	private static function fields( array $input, string $key ): array {
		return isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
	}

	/**
	 * Errors with prefixed keys.
	 *
	 * @param string               $prefix Prefix.
	 * @param array<string,string> $errors Errors.
	 * @return array<string,string>
	 */
	private static function prefixed( string $prefix, array $errors ): array {
		$out = array();
		foreach ( $errors as $field => $message ) {
			$out[ $prefix . $field ] = $message;
		}

		return $out;
	}

	/**
	 * A list of messages as one field error.
	 *
	 * @param string   $field  Field.
	 * @param string[] $errors Messages.
	 * @return array<string,string>
	 */
	private static function listed( string $field, array $errors ): array {
		return array() === $errors ? array() : array( $field => implode( ' ', $errors ) );
	}

	/**
	 * A refused place().
	 *
	 * @param array<string,string> $errors Errors.
	 * @return array{errors:array<string,string>,result:null}
	 */
	private static function outcome( array $errors ): array {
		return array(
			'errors' => $errors,
			'result' => null,
		);
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What happened.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- checkout failures must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
