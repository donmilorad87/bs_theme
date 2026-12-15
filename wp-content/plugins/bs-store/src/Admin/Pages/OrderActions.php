<?php
/**
 * Form handlers of the Orders page: bulk status change and every change made on the page of one order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderMessage;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderServices;
use RuntimeException;

/**
 * Each handler checks AdminController::CAPABILITY and the order's nonce (bs-store-order-<id>), calls one order
 * service, and goes back to the order with "saved" or the service's message. The services do the arithmetic.
 */
final class OrderActions {

	/** Handlers: admin_post_bs_store_<key> => method. */
	private const ACTIONS = array(
		'orders_bulk'    => 'handle_bulk',
		'order_state'    => 'handle_state',
		'order_payment'  => 'handle_payment',
		'order_tracking' => 'handle_tracking',
		'order_invoice'  => 'handle_invoice',
		'order_address'  => 'handle_address',
		'order_line'     => 'handle_line',
		'order_line_add' => 'handle_line_add',
		'order_discount' => 'handle_discount',
		'order_refund'   => 'handle_refund',
		'order_message'  => 'handle_message',
	);

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly Configuration $config ) {}

	/**
	 * Adds the handlers.
	 */
	public function register(): void {
		foreach ( self::ACTIONS as $action => $method ) {
			add_action( 'admin_post_bs_store_' . $action, array( $this, $method ) );
		}
	}

	/**
	 * Gives every ticked order the chosen status.
	 */
	public function handle_bulk(): void {
		OrderAdmin::guard( 'bs-store-orders-bulk' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$ids   = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) : array();
		$state = isset( $_POST['id_order_state'] ) ? absint( wp_unslash( $_POST['id_order_state'] ) ) : 0;
		// phpcs:enable
		$done = array() !== $ids && $state > 0;
		foreach ( $done ? $ids : array() as $id ) {
			$order = Order::find( $id );
			try {
				if ( null === $order ) {
					throw new RuntimeException( 'gone' );
				}
				$this->services()->states->change( $order, $state, get_current_user_id() );
			} catch ( RuntimeException $e ) {
				OrderAdmin::log( 'Bulk status change of order ' . $id . ': ' . $e->getMessage() );
				$done = false;
			}
		}
		do_action( 'bs_store_catalog_changed' );
		OrderAdmin::redirect( wp_get_referer() ? (string) wp_get_referer() : OrderAdmin::url( OrdersPage::SLUG ), $done ? 'saved' : 'failed' );
	}

	/**
	 * New status.
	 */
	public function handle_state(): void {
		$order = $this->posted_order();
		$state = $this->posted_int( 'id_order_state' );
		$this->finish(
			$order,
			function () use ( $order, $state ): void {
				$this->services()->states->change( $order, $state, get_current_user_id() );
				// A status can take or give back stock.
				do_action( 'bs_store_catalog_changed' );
			}
		);
	}

	/**
	 * Payment received (or, negative, paid back).
	 */
	public function handle_payment(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$amount = isset( $_POST['amount'] ) ? ProductFields::decimal( ltrim( sanitize_text_field( wp_unslash( $_POST['amount'] ) ), '-' ) ) : null;
		$sign   = isset( $_POST['amount'] ) && str_starts_with( trim( sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ), '-' ) ? -1 : 1;
		$method = isset( $_POST['payment_method'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_method'] ) ) : '';
		$tx     = isset( $_POST['transaction_id'] ) ? sanitize_text_field( wp_unslash( $_POST['transaction_id'] ) ) : '';
		// phpcs:enable
		$this->finish(
			$order,
			function () use ( $order, $amount, $sign, $method, $tx ): void {
				if ( null === $amount || '' === $method || null === $this->services()->order_payments->add( $order, $sign * $amount, $method, $tx ) ) {
					throw new RuntimeException( esc_html__( 'Enter the payment method and an amount other than 0.', 'bs-store' ) );
				}
			}
		);
	}

	/**
	 * Tracking number of the parcel.
	 */
	public function handle_tracking(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$number = isset( $_POST['tracking_number'] ) ? sanitize_text_field( wp_unslash( $_POST['tracking_number'] ) ) : '';
		$notify = ! empty( $_POST['notify'] );
		// phpcs:enable
		$this->finish( $order, fn() => $this->services()->editor->set_tracking( $order, $number, $notify ) );
	}

	/**
	 * Makes the invoice of an order that has none.
	 */
	public function handle_invoice(): void {
		$order = $this->posted_order();
		$this->finish( $order, fn() => $this->services()->states->generate_invoice( $order ) );
	}

	/**
	 * Another address of the customer for delivery or invoice.
	 */
	public function handle_address(): void {
		$order = $this->posted_order();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$which = isset( $_POST['which'] ) ? sanitize_key( wp_unslash( $_POST['which'] ) ) : '';
		$this->finish( $order, fn() => $this->services()->editor->set_address( $order, $which, $this->posted_int( 'id_address' ) ) );
	}

	/**
	 * Saves the quantity and price of a line, or removes it.
	 */
	public function handle_line(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$remove = isset( $_POST['op'] ) && 'remove' === sanitize_key( wp_unslash( $_POST['op'] ) );
		$price  = isset( $_POST['unit_price'] ) ? ProductFields::decimal( sanitize_text_field( wp_unslash( $_POST['unit_price'] ) ) ) : null;
		// phpcs:enable
		$line     = $this->posted_int( 'id_order_detail' );
		$quantity = $this->posted_int( 'quantity' );
		$this->finish(
			$order,
			function () use ( $order, $remove, $price, $line, $quantity ): void {
				if ( $remove ) {
					$this->services()->editor->remove_line( $order, $line );
					return;
				}
				if ( null === $price ) {
					throw new RuntimeException( esc_html__( 'Enter a price of 0 or more.', 'bs-store' ) );
				}
				$this->services()->editor->update_line( $order, $line, $quantity, $price );
			}
		);
	}

	/**
	 * Adds a product chosen with the picker.
	 */
	public function handle_line_add(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$ids   = isset( $_POST['product'] ) && is_array( $_POST['product'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['product'] ) ) ) ) : array();
		$raw   = isset( $_POST['unit_price'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['unit_price'] ) ) ) : '';
		$price = '' === $raw ? null : ProductFields::decimal( $raw );
		// phpcs:enable
		$quantity  = max( 1, $this->posted_int( 'quantity' ) );
		$attribute = $this->posted_int( 'id_product_attribute' );
		$this->finish(
			$order,
			function () use ( $order, $ids, $raw, $price, $quantity, $attribute ): void {
				if ( '' !== $raw && null === $price ) {
					throw new RuntimeException( esc_html__( 'Enter a price of 0 or more, or leave it empty for the customer\'s price.', 'bs-store' ) );
				}
				$this->services()->editor->add_line( $order, $ids[0] ?? 0, $attribute, $quantity, $price );
			}
		);
	}

	/**
	 * Adds or removes a discount.
	 */
	public function handle_discount(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$remove = isset( $_POST['op'] ) && 'remove' === sanitize_key( wp_unslash( $_POST['op'] ) );
		$name   = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$value  = isset( $_POST['value'] ) ? ProductFields::decimal( sanitize_text_field( wp_unslash( $_POST['value'] ) ) ) : null;
		// phpcs:enable
		$row = $this->posted_int( 'id_order_cart_rule' );
		$this->finish(
			$order,
			fn() => $remove
				? $this->services()->editor->remove_discount( $order, $row )
				: $this->services()->editor->add_discount( $order, $name, $type, $value ?? 0.0 )
		);
	}

	/**
	 * Credit slip for chosen quantities and shipping (standard refund, partial refund or returned products).
	 */
	public function handle_refund(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$quantities = isset( $_POST['refund'] ) && is_array( $_POST['refund'] ) ? array_map( 'absint', wp_unslash( $_POST['refund'] ) ) : array();
		$shipping   = isset( $_POST['shipping'] ) ? ProductFields::decimal( sanitize_text_field( wp_unslash( $_POST['shipping'] ) ) ) : 0.0;
		$restock    = ! empty( $_POST['restock'] );
		$voucher    = ! empty( $_POST['voucher'] );
		// phpcs:enable
		$quantities = array_combine( array_map( 'absint', array_keys( $quantities ) ), array_values( $quantities ) );
		$this->finish(
			$order,
			function () use ( $order, $quantities, $shipping, $restock, $voucher ): void {
				$this->services()->slips->create( $order, $quantities, $shipping ?? -1.0, $restock, $voucher );
				if ( $restock ) {
					do_action( 'bs_store_catalog_changed' );
				}
			}
		);
	}

	/**
	 * Message to the customer or private note; a predefined message fills an empty text.
	 */
	public function handle_message(): void {
		$order = $this->posted_order();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_order().
		$text    = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$private = ! empty( $_POST['private'] );
		// phpcs:enable
		$predefined = OrderMessage::find( $this->posted_int( 'id_order_message' ) );
		if ( '' === trim( $text ) && null !== $predefined ) {
			$text = (string) $predefined->get( 'message' );
		}
		$this->finish(
			$order,
			function () use ( $order, $text, $private ): void {
				if ( ! $this->services()->messages->add( $order, $text, get_current_user_id(), $private ) ) {
					throw new RuntimeException( esc_html__( 'The message was not saved or not sent. Write a message; if it was saved but not sent, check the site\'s email settings.', 'bs-store' ) );
				}
			}
		);
	}

	/**
	 * Runs a change and goes back to the order; a refused change shows its message there.
	 *
	 * @param Order    $order Order.
	 * @param callable $work  The change; throws RuntimeException with a message for the shop owner.
	 */
	private function finish( Order $order, callable $work ): never {
		try {
			$work();
		} catch ( RuntimeException $e ) {
			OrderAdmin::log( 'Order ' . $order->id() . ': ' . $e->getMessage() );
			OrderAdmin::flash( $e->getMessage() );
			OrderAdmin::redirect( OrderAdmin::order_url( $order->id() ), 'failed' );
		}
		OrderAdmin::redirect( OrderAdmin::order_url( $order->id() ), 'saved' );
	}

	/**
	 * Checks permission and nonce of a posted order form and loads the order.
	 */
	private function posted_order(): Order {
		$id = $this->posted_int( 'id_order' );
		OrderAdmin::guard( 'bs-store-order-' . $id );
		$order = Order::find( $id );
		if ( null === $order ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return $order;
	}

	/**
	 * A posted whole number of 0 or more.
	 *
	 * @param string $name Field name.
	 */
	private function posted_int( string $name ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller checks the nonce (posted_order / guard) before acting on it.
		return isset( $_POST[ $name ] ) ? absint( wp_unslash( $_POST[ $name ] ) ) : 0;
	}

	/**
	 * Order services.
	 */
	private function services(): OrderServices {
		return OrderAdmin::services( $this->config );
	}
}
