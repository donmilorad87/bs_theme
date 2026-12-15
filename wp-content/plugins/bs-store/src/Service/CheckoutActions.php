<?php
/**
 * The forms of the checkout and of "My account": one place that turns a submitted form into service calls.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Payment\PaymentResult;
use Closure;
use RuntimeException;

/**
 * Called the same way by the REST routes (the store script) and by the plain form posts (no JavaScript), after the
 * controller checked the nonce. Input is the raw, unslashed form; every value is sanitised here or by the service it
 * goes to. Ids of orders and addresses are only ever used through AccountService, which checks the owner.
 */
final class CheckoutActions {

	/** Checkout forms. */
	public const CHECKOUT = array( 'guest', 'address', 'addresses', 'shipping', 'order', 'voucher_add', 'voucher_remove' );

	/** Account forms (logged-in customers only). */
	public const ACCOUNT = array( 'address_save', 'address_delete', 'identity', 'message', 'return', 'reorder' );

	/** Longest message to the shop. */
	private const MAX_MESSAGE = 1600;

	/**
	 * Constructor.
	 *
	 * @param Configuration   $config   Store settings.
	 * @param StoreLinks      $links    Store URLs.
	 * @param CheckoutService $checkout Checkout of the request.
	 * @param AccountService  $accounts Customer's own rows.
	 * @param CartRuleService $rules    Vouchers.
	 * @param Closure         $orders   fn(): OrderServices.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly StoreLinks $links,
		private readonly CheckoutService $checkout,
		private readonly AccountService $accounts,
		private readonly CartRuleService $rules,
		private readonly Closure $orders
	) {}

	/**
	 * Runs a form.
	 *
	 * @param string              $action One of CHECKOUT or ACCOUNT.
	 * @param array<string,mixed> $input  Form values, unslashed.
	 * @return array{errors:array<string,string>,redirect:string,external:bool} Where to go when there are no errors; external for a payment gateway.
	 */
	public function run( string $action, array $input ): array {
		if ( in_array( $action, self::ACCOUNT, true ) ) {
			return $this->account( $action, $input );
		}

		return match ( $action ) {
			'guest'          => self::result( $this->checkout->start_guest( $input ), $this->next( CheckoutRules::STEP_ADDRESS ) ),
			'address'        => self::result( $this->checkout->save_address_forms( $input ), $this->next( CheckoutRules::STEP_SHIPPING ) ),
			'addresses'      => self::result( $this->checkout->choose_addresses( absint( $input['id_address_delivery'] ?? 0 ), empty( $input['same_address'] ) ? absint( $input['id_address_invoice'] ?? 0 ) : 0 ), $this->next( CheckoutRules::STEP_SHIPPING ) ),
			'shipping'       => self::result( $this->checkout->save_shipping( $input ), $this->next( CheckoutRules::STEP_PAYMENT ) ),
			'order'          => $this->place( $input ),
			'voucher_add'    => $this->add_voucher( $input ),
			'voucher_remove' => $this->remove_voucher( $input ),
			default          => self::result( array( 'form' => __( 'This form is unknown.', 'bs-store' ) ), '' ),
		};
	}

	/**
	 * Address after a checkout form: the next step (five steps) or that section of the one-page checkout.
	 *
	 * @param string $step Step.
	 */
	public function next( string $step ): string {
		if ( CheckoutRules::ONE_PAGE === (string) $this->config->get( 'BS_ORDER_PROCESS_TYPE', '0' ) ) {
			return $this->links->checkout() . '#bs-store-checkout-' . $step;
		}

		return $this->links->checkout_step( $step );
	}

	/**
	 * "Place order".
	 *
	 * @param array<string,mixed> $input payment_method, tos, message.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function place( array $input ): array {
		$outcome = $this->checkout->place( ( $this->orders )(), sanitize_key( (string) ( $input['payment_method'] ?? '' ) ), ! empty( $input['tos'] ), (string) ( $input['message'] ?? '' ) );
		$result  = $outcome['result'];
		if ( null === $result ) {
			return self::result( $outcome['errors'], '' );
		}

		if ( PaymentResult::REDIRECT === $result->type ) {
			StoreEvents::checkout_step( $this->checkout->cart(), StoreEvents::STEP_PAYMENT_STARTED );
		}

		return match ( $result->type ) {
			PaymentResult::REDIRECT => array(
				'errors'   => array(),
				'redirect' => $result->url,
				'external' => true,
			),
			PaymentResult::PENDING  => self::result( array(), add_query_arg( 'status', 'pending', $this->links->order_confirmation() ) ),
			default                 => self::result( array(), null === $result->order ? '' : $this->links->order_confirmation( $result->order->id(), (string) $result->order->get( 'secure_key' ) ) ),
		};
	}

	/**
	 * Adds a voucher code to the cart.
	 *
	 * @param array<string,mixed> $input code, step.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function add_voucher( array $input ): array {
		$cart = $this->checkout->cart();
		$code = mb_substr( trim( sanitize_text_field( (string) ( $input['code'] ?? '' ) ) ), 0, 254 );
		if ( null === $cart || '' === $code ) {
			return self::result( array( 'code' => null === $cart ? CheckoutRules::refusal_message( 'empty' ) : CheckoutRules::field_message( 'required' ) ), '' );
		}
		$added = $this->rules->add_to_cart( $cart->id(), $code );

		return self::result( $added['ok'] ? array() : array( 'code' => (string) $added['message'] ), $this->back( $input ) );
	}

	/**
	 * Removes a voucher from the cart (only from this visitor's cart).
	 *
	 * @param array<string,mixed> $input id_cart_rule, step.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function remove_voucher( array $input ): array {
		$cart = $this->checkout->cart();
		if ( null !== $cart ) {
			$this->rules->remove_from_cart( $cart->id(), absint( $input['id_cart_rule'] ?? 0 ) );
		}

		return self::result( array(), $this->back( $input ) );
	}

	/**
	 * Account forms.
	 *
	 * @param string              $action Action.
	 * @param array<string,mixed> $input  Form.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function account( string $action, array $input ): array {
		$customer = $this->checkout->is_guest() ? null : $this->checkout->customer();
		if ( null === $customer ) {
			return self::result( array( 'form' => __( 'Please sign in.', 'bs-store' ) ), '' );
		}
		$id_order = absint( $input['id_order'] ?? 0 );

		return match ( $action ) {
			'address_save'   => $this->save_address( $customer, $input ),
			'address_delete' => self::result( $this->accounts->delete_address( $customer->id(), absint( $input['id_address'] ?? 0 ) ) ? array() : array( 'form' => __( 'This address cannot be deleted.', 'bs-store' ) ), $this->links->my_account( 'addresses', array( 'bs_store_notice' => 'deleted' ) ) ),
			'identity'       => self::result( $this->accounts->save_identity( $customer, $input ), $this->links->my_account( 'identity', array( 'bs_store_notice' => 'saved' ) ) ),
			'message'        => $this->message( $customer, $id_order, (string) ( $input['message'] ?? '' ) ),
			'return'         => $this->request_return( $customer, $id_order, $input ),
			default          => $this->reorder( $customer, $id_order ),
		};
	}

	/**
	 * Saves an address from "My account"; back=checkout returns to the checkout's address step.
	 *
	 * @param Customer            $customer Customer.
	 * @param array<string,mixed> $input    Form.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function save_address( Customer $customer, array $input ): array {
		$saved = $this->accounts->save_address( $customer->id(), absint( $input['id_address'] ?? 0 ), $input );
		$back  = 'checkout' === ( $input['back'] ?? '' ) ? $this->next( CheckoutRules::STEP_ADDRESS ) : $this->links->my_account( 'addresses', array( 'bs_store_notice' => 'saved' ) );

		return self::result( $saved['errors'], $back );
	}

	/**
	 * A message from the customer about one of their orders.
	 *
	 * @param Customer $customer Customer.
	 * @param int      $id_order Order.
	 * @param string   $message  Text.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function message( Customer $customer, int $id_order, string $message ): array {
		$order   = $this->accounts->order( $customer->id(), $id_order );
		$message = trim( sanitize_textarea_field( $message ) );
		if ( null === $order ) {
			return self::result( array( 'form' => __( 'This order cannot be found.', 'bs-store' ) ), '' );
		}
		if ( '' === $message || mb_strlen( $message ) > self::MAX_MESSAGE ) {
			return self::result( array( 'message' => '' === $message ? CheckoutRules::field_message( 'required' ) : CheckoutRules::field_message( 'too_long' ) ), '' );
		}
		$messages = ( $this->orders )()->messages;
		$before   = count( $messages->messages( $order, false ) );
		// add() is also false when only the shop's notice email failed (logged by the mailer); the message is then saved all the same.
		$messages->add( $order, $message, 0 );
		$saved = count( $messages->messages( $order, false ) ) > $before;

		return self::result( $saved ? array() : array( 'message' => __( 'Your message could not be sent. Please try again.', 'bs-store' ) ), $this->order_url( $id_order, 'sent' ) );
	}

	/**
	 * A return request for an order of the customer.
	 *
	 * @param Customer            $customer Customer.
	 * @param int                 $id_order Order.
	 * @param array<string,mixed> $input    quantities (id_order_detail => quantity), question.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function request_return( Customer $customer, int $id_order, array $input ): array {
		$order = $this->accounts->order( $customer->id(), $id_order );
		if ( null === $order ) {
			return self::result( array( 'form' => __( 'This order cannot be found.', 'bs-store' ) ), '' );
		}
		$quantities = array();
		foreach ( is_array( $input['quantities'] ?? null ) ? $input['quantities'] : array() as $id_detail => $quantity ) {
			$quantities[ absint( $id_detail ) ] = absint( $quantity );
		}
		try {
			( $this->orders )()->returns->request( $order, $customer->id(), $quantities, mb_substr( sanitize_textarea_field( (string) ( $input['question'] ?? '' ) ), 0, self::MAX_MESSAGE ) );
		} catch ( RuntimeException $e ) {
			return self::result( array( 'quantities' => $e->getMessage() ), '' );
		}

		return self::result( array(), $this->order_url( $id_order, 'return' ) );
	}

	/**
	 * Puts the products of a past order into the cart again (unless BS_DISALLOW_HISTORY_REORDERING).
	 *
	 * @param Customer $customer Customer.
	 * @param int      $id_order Order.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private function reorder( Customer $customer, int $id_order ): array {
		$order = $this->accounts->order( $customer->id(), $id_order );
		if ( null === $order || '1' === $this->config->get( 'BS_DISALLOW_HISTORY_REORDERING', '0' ) ) {
			return self::result( array( 'form' => __( 'This order cannot be ordered again.', 'bs-store' ) ), '' );
		}
		foreach ( OrderDetail::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => 1000,
			)
		)['rows'] as $line ) {
			// A product that can no longer be sold is left out; the cart page shows what is in the cart.
			$this->checkout->carts()->add( (int) $line->get( 'product_id' ), (int) $line->get( 'product_attribute_id' ), (int) $line->get( 'product_quantity' ) );
		}

		return self::result( array(), $this->links->cart() );
	}

	/**
	 * Order detail page with a notice.
	 *
	 * @param int    $id_order Order.
	 * @param string $notice   Notice key.
	 */
	private function order_url( int $id_order, string $notice ): string {
		return $this->links->my_account(
			'order',
			array(
				'id_order'        => $id_order,
				'bs_store_notice' => $notice,
			)
		);
	}

	/**
	 * Where a voucher form returns to: the checkout step it was sent from.
	 *
	 * @param array<string,mixed> $input Form.
	 */
	private function back( array $input ): string {
		$step = sanitize_key( (string) ( $input['step'] ?? '' ) );

		return in_array( $step, CheckoutRules::STEPS, true ) ? $this->next( $step ) : $this->next( CheckoutRules::STEP_SUMMARY );
	}

	/**
	 * Result of a form.
	 *
	 * @param array<string,string> $errors   Errors.
	 * @param string               $redirect Where to go when there are none.
	 * @return array{errors:array<string,string>,redirect:string,external:bool}
	 */
	private static function result( array $errors, string $redirect ): array {
		return array(
			'errors'   => $errors,
			'redirect' => $redirect,
			'external' => false,
		);
	}
}
