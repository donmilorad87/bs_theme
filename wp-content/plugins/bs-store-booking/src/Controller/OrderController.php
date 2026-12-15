<?php
/**
 * Bookings follow the store: availability replaces the stock check, orders confirm and cancel bookings, customers
 * cancel orders of bookings from their account.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Controller;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreBooking\Model\BookingProduct;
use BlazingSun\StoreBooking\Service\BookingRepository;
use BlazingSun\StoreBooking\Service\BookingRules;
use BlazingSun\StoreBooking\Service\BookingService;
use RuntimeException;

/**
 * Uses the store's hooks only: bs_store_stock_is_available, bs_store_order_created, bs_store_order_state_changed.
 */
final class OrderController {

	/** Nonce action prefix of the customer's cancel form (followed by the order id). */
	public const CANCEL_NONCE = 'bs_store_booking_cancel_';

	/**
	 * Cart the current request works on when it is not the visitor's cookie cart yet (a cart created in this
	 * request); 0 = the request's cart.
	 *
	 * @var int
	 */
	private int $cart_override = 0;

	/**
	 * Whether products are bookable, by id, for this request.
	 *
	 * @var array<int,bool>
	 */
	private array $bookable = array();

	/**
	 * Constructor.
	 *
	 * @param BookingService      $bookings Bookings.
	 * @param array<string,mixed> $services BS Store services (bs_store_loaded): config, shop, cart_api, orders.
	 */
	public function __construct(
		private readonly BookingService $bookings,
		private readonly array $services
	) {}

	/**
	 * Hooks into BS Store.
	 */
	public function register(): void {
		add_filter( 'bs_store_stock_is_available', array( $this, 'stock' ), 10, 4 );
		add_action( 'bs_store_order_state_changed', array( $this, 'state_changed' ), 10, 3 );
		add_action( 'bs_store_order_created', array( $this, 'order_created' ) );
		add_action( 'admin_post_bs_store_booking_cancel', array( $this, 'handle_cancel' ) );
	}

	/**
	 * Whether a product is bookable (once per request).
	 *
	 * @param int $id_product Product.
	 */
	public function is_bookable( int $id_product ): bool {
		$this->bookable[ $id_product ] ??= BookingProduct::bookable( $id_product );

		return $this->bookable[ $id_product ];
	}

	/**
	 * Runs work (an add to the cart) for a cart that the request's cookie does not name yet.
	 *
	 * @param int      $id_cart Cart.
	 * @param callable $work    Work.
	 * @return mixed What the work returned.
	 */
	public function with_cart( int $id_cart, callable $work ) {
		$this->cart_override = $id_cart;
		try {
			return $work();
		} finally {
			$this->cart_override = 0;
		}
	}

	/**
	 * Filter bs_store_stock_is_available: a bookable product has no stock; its cart quantity must be exactly the
	 * units of the cart's live holds. A plain add-to-cart, a changed quantity or a hold that ran out is refused.
	 *
	 * @param mixed $available  Decision so far (null = the stock decides).
	 * @param mixed $id_product Product.
	 * @param mixed $ipa        Combination.
	 * @param mixed $wanted     Quantity the cart would hold.
	 * @return mixed
	 */
	public function stock( $available, $id_product, $ipa, $wanted ) {
		unset( $ipa );
		if ( ! $this->is_bookable( (int) $id_product ) ) {
			return $available;
		}
		$id_cart = $this->cart_override;
		if ( 0 === $id_cart ) {
			$cart_api = $this->services['cart_api'];
			$cart     = $cart_api instanceof CartController ? $cart_api->service()->current() : null;
			$id_cart  = null === $cart ? 0 : $cart->id();
		}
		$held = 0 === $id_cart ? 0 : $this->bookings->repository()->held_units( $id_cart, (int) $id_product, time() );

		return BookingRules::quantity_matches( (int) $wanted, $held );
	}

	/**
	 * Action bs_store_order_created: the order's cart bookings are confirmed (already done on its first status; safe twice).
	 *
	 * @param mixed $order Order.
	 */
	public function order_created( $order ): void {
		if ( $order instanceof Order ) {
			$this->bookings->confirm_order( $order->id(), (int) $order->get( 'id_cart' ), (int) $order->get( 'id_customer' ), time() );
		}
	}

	/**
	 * Action bs_store_order_state_changed. The first status of a new order comes before its confirmation email, so the
	 * bookings are confirmed and named on the order lines here; cancelled, refunded or payment error frees the time.
	 *
	 * @param mixed $order Order.
	 * @param mixed $old   Previous status (null for a new order).
	 * @param mixed $state New status.
	 */
	public function state_changed( $order, $old, $state ): void {
		if ( ! $order instanceof Order || ! $state instanceof OrderState ) {
			return;
		}
		if ( ! $old instanceof OrderState ) {
			$this->order_created( $order );
		}
		$this->bookings->follow_order_state( $order->id(), $state->id(), $this->cancelling_states() );
	}

	/**
	 * Order statuses that free the booked time: cancelled, refunded, payment error.
	 *
	 * @return int[]
	 */
	public function cancelling_states(): array {
		$config = $this->services['config'];
		$get    = static fn( string $name, string $fallback ): int => $config instanceof Configuration ? (int) $config->get( $name, $fallback ) : (int) $fallback;

		return array( $get( 'BS_OS_CANCELED', '5' ), $get( 'BS_OS_REFUND', '6' ), $get( 'BS_OS_ERROR', '7' ) );
	}

	/**
	 * The customer cancels an order of bookings from "My bookings" (admin-post.php, signed in, own order, in time).
	 * The order gets the cancelled status through the store, which frees the times and sends the status email.
	 */
	public function handle_cancel(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line, with the order id in the action.
		$id_order = isset( $_POST['id_order'] ) ? absint( wp_unslash( $_POST['id_order'] ) ) : 0;
		check_admin_referer( self::CANCEL_NONCE . $id_order );
		$back     = StorefrontBookingController::page_url();
		$customer = is_user_logged_in() ? Customer::find_by_user( get_current_user_id() ) : null;
		$order    = Order::find( $id_order );
		if ( null === $customer || null === $order || ! $this->cancellable( $order, $customer->id() ) ) {
			wp_safe_redirect( add_query_arg( 'bs_booking_notice', 'refused', $back ) );
			exit;
		}
		try {
			( $this->services['orders'] )()->states->change( $order, $this->cancelling_states()[0], 0 );
			$notice = 'cancelled';
		} catch ( RuntimeException $e ) {
			BookingRepository::log( 'Customer ' . $customer->id() . ' cancelling order ' . $id_order . ' failed: ' . $e->getMessage() );
			$notice = 'failed';
		}
		wp_safe_redirect( add_query_arg( 'bs_booking_notice', $notice, $back ) );
		exit;
	}

	/**
	 * Whether a customer may cancel this order now.
	 *
	 * @param Order $order       Order.
	 * @param int   $id_customer Customer asking.
	 */
	public function cancellable( Order $order, int $id_customer ): bool {
		if ( (int) $order->get( 'id_customer' ) !== $id_customer ) {
			return false;
		}
		$rows   = array_map(
			static fn( $booking ): array => array(
				'id_customer' => (int) $booking->get( 'id_customer' ),
				'status'      => (string) $booking->get( 'status' ),
				'start'       => BookingRepository::utc( (string) $booking->get( 'date_start' ) ),
			),
			$this->bookings->repository()->for_order( $order->id() )
		);
		$config = $this->services['config'];
		$hours  = $config instanceof Configuration ? (int) $config->get( 'BS_BOOKING_CANCEL_HOURS', '24' ) : 0;

		return BookingRules::order_cancellable( $rows, $id_customer, $this->only_bookings( $order->id() ), time(), $hours );
	}

	/**
	 * Whether every line of an order is a bookable product.
	 *
	 * @param int $id_order Order.
	 */
	private function only_bookings( int $id_order ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$others = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i d LEFT JOIN %i b ON b.id_product = d.product_id AND b.is_bookable = 1 WHERE d.id_order = %d AND b.id_product IS NULL', $wpdb->prefix . 'bs_store_order_detail', BookingProduct::table(), $id_order ) );

		return 0 === $others;
	}
}
