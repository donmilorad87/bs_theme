<?php
/**
 * Shopping Carts: the list of carts, the page of one cart, "create an order from this cart" and "add new order"
 * (the shop builds a cart for a customer, then orders it).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\CartProduct;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\ProductRepository;
use Closure;
use RuntimeException;
use Throwable;

/**
 * Prices of a cart are worked out as its customer sees them (the request runs as that user for a moment, as
 * OrderServices does), so the shop sees what the order will cost.
 */
final class CartsPage implements CustomScreenInterface {

	public const SLUG      = 'bs-store-carts';
	private const PER_PAGE = 25;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_new_cart', array( $this, 'handle_new_cart' ) );
		add_action( 'admin_post_bs_store_cart_order', array( $this, 'handle_order' ) );
	}

	/**
	 * Prints the list, a cart, or the "add new order" form.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$filter = isset( $_GET['ordered'] ) ? sanitize_key( wp_unslash( $_GET['ordered'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		if ( 'new' === $action ) {
			wp_enqueue_script_module( 'bs-store-order', plugins_url( 'assets/js/admin/order/bootstrap.js', $this->plugin_file ), array(), $version );
			$bs_store = array( 'errors' => $this->take_errors() );
			require dirname( $this->plugin_file ) . '/templates/admin/new-order.php';
			return;
		}
		if ( $id > 0 ) {
			$bs_store = $this->view_data( $id );
			require dirname( $this->plugin_file ) . '/templates/admin/cart.php';
			return;
		}
		$bs_store = $this->list_data( in_array( $filter, array( 'yes', 'no' ), true ) ? $filter : '', $paged );
		require dirname( $this->plugin_file ) . '/templates/admin/carts.php';
	}

	/**
	 * Address of the page.
	 *
	 * @param array<string,int|string> $args Query arguments.
	 */
	public static function url( array $args = array() ): string {
		return OrderAdmin::url( self::SLUG, $args );
	}

	/**
	 * "Add new order": makes a new cart for the chosen customer with the chosen products, then shows it.
	 */
	public function handle_new_cart(): void {
		OrderAdmin::guard( 'bs_store_new_cart' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified by guard().
		$customer_ids = isset( $_POST['id_customer'] ) && is_array( $_POST['id_customer'] ) ? array_filter( array_map( 'absint', wp_unslash( $_POST['id_customer'] ) ) ) : array();
		$products     = isset( $_POST['products'] ) && is_array( $_POST['products'] ) ? array_map( 'absint', wp_unslash( $_POST['products'] ) ) : array();
		$quantities   = isset( $_POST['quantities'] ) && is_array( $_POST['quantities'] ) ? array_map( 'absint', wp_unslash( $_POST['quantities'] ) ) : array();
		// phpcs:enable
		$customer = array() === $customer_ids ? null : Customer::find( (int) reset( $customer_ids ) );
		if ( null === $customer || 1 === (int) $customer->get( 'deleted' ) || array() === array_filter( $products ) ) {
			$this->keep_errors( array( __( 'Choose a customer and at least one product.', 'bs-store' ) ) );
			OrderAdmin::redirect( self::url( array( 'action' => 'new' ) ), 'failed' );
		}
		$cart = $this->new_cart( $customer );
		if ( null === $cart ) {
			OrderAdmin::redirect( self::url( array( 'action' => 'new' ) ), 'failed' );
		}
		$service = $this->service( $cart );
		$errors  = array();
		foreach ( $products as $index => $id_product ) {
			if ( $id_product > 0 ) {
				$errors = array_merge( $errors, $this->as_customer( $cart, static fn(): array => $service->add( $id_product, 0, max( 1, (int) ( $quantities[ $index ] ?? 1 ) ) ) ) );
			}
		}
		$this->keep_errors( $errors );
		OrderAdmin::redirect( self::url( array( 'id' => $cart->id() ) ), array() === $errors ? 'saved' : 'failed' );
	}

	/**
	 * "Create an order from this cart": addresses, carrier, then OrderService::create_from_cart().
	 */
	public function handle_order(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by guard() with the cart id in the action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( self::SLUG . '-' . $id );
		$cart = Cart::find( $id );
		if ( null === $cart || 0 === (int) $cart->get( 'id_customer' ) ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$delivery = isset( $_POST['id_address_delivery'] ) ? absint( wp_unslash( $_POST['id_address_delivery'] ) ) : 0;
		$invoice  = isset( $_POST['id_address_invoice'] ) ? absint( wp_unslash( $_POST['id_address_invoice'] ) ) : 0;
		$carrier  = isset( $_POST['id_carrier'] ) ? absint( wp_unslash( $_POST['id_carrier'] ) ) : 0;
		$state    = isset( $_POST['id_order_state'] ) ? absint( wp_unslash( $_POST['id_order_state'] ) ) : 0;
		$label    = isset( $_POST['payment'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['payment'] ) ) ) : '';
		// phpcs:enable
		$service = $this->service( $cart );
		$errors  = $service->set_addresses( $delivery, $invoice );
		if ( array() === $errors && $carrier > 0 ) {
			$errors = $this->as_customer( $cart, static fn(): array => $service->set_carrier( $carrier ) );
		}
		if ( array() === $errors ) {
			$order = $this->place( $cart, '' === $label ? __( 'Back office', 'bs-store' ) : $label, $state, $errors );
			if ( null !== $order ) {
				OrderAdmin::redirect( OrderAdmin::order_url( $order->id() ), 'saved' );
			}
		}
		$this->keep_errors( $errors );
		OrderAdmin::redirect( self::url( array( 'id' => $cart->id() ) ), 'failed' );
	}

	/**
	 * Places the order; on failure adds the reason to $errors and returns null.
	 *
	 * @param Cart     $cart   Cart, with addresses and carrier set.
	 * @param string   $label  Payment method name stored on the order.
	 * @param int      $state  First status.
	 * @param string[] $errors Errors, filled on failure.
	 */
	private function place( Cart $cart, string $label, int $state, array &$errors ): ?Order {
		$orders = OrderAdmin::services( $this->config )->orders;
		try {
			$fresh = Cart::find( $cart->id() ) ?? $cart;
			$found = OrderState::find( $state );
			// A status that counts as validated must be paid in full, otherwise the order gets the payment error status.
			$paid = null !== $found && 1 === (int) $found->get( 'logable' ) ? (float) $orders->totals_for( $fresh )['paid_incl'] : 0.0;

			return $orders->create_from_cart( $fresh, mb_substr( $label, 0, 255 ), $state, $paid, array( 'module' => 'backoffice' ) );
		} catch ( RuntimeException $e ) {
			OrderAdmin::log( 'Back-office order from cart ' . $cart->id() . ' failed: ' . $e->getMessage() );
			$errors[] = $e->getMessage();

			return null;
		}
	}

	/**
	 * A new, empty cart for a customer, with the customer's first address.
	 *
	 * @param Customer $customer Customer.
	 */
	private function new_cart( Customer $customer ): ?Cart {
		$shop    = OrderAdmin::shop( $this->config );
		$address = Address::paginate(
			array(
				'where'    => array( 'id_customer' => $customer->id() ),
				'per_page' => 1,
			)
		)['rows'][0] ?? null;
		$cart    = new Cart(
			array(
				'id_shop'             => $shop->shop_id(),
				'id_shop_group'       => $shop->shop_group_id(),
				'id_currency'         => (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ),
				'id_customer'         => $customer->id(),
				'id_address_delivery' => null === $address ? 0 : $address->id(),
				'id_address_invoice'  => null === $address ? 0 : $address->id(),
				'secure_key'          => wp_generate_password( CartRules::KEY_LENGTH, false, false ),
				'delivery_option'     => '',
				'gift_message'        => '',
			)
		);
		if ( ! $cart->save() ) {
			OrderAdmin::log( 'Creating a cart for customer ' . $customer->id() . ' failed.' );
			return null;
		}

		return $cart;
	}

	/**
	 * Cart service of a cart, acting for its customer.
	 *
	 * @param Cart $cart Cart.
	 */
	private function service( Cart $cart ): CartService {
		return OrderAdmin::cart_service( $this->config, $cart->id() . ':' . $cart->get( 'secure_key' ), self::user_of( $cart ) );
	}

	/**
	 * Runs a pricing step as the cart's customer, then goes back to the shop user.
	 *
	 * @param Cart    $cart Cart.
	 * @param Closure $step What to run.
	 * @return mixed What the step returned.
	 */
	private function as_customer( Cart $cart, Closure $step ): mixed {
		$previous = get_current_user_id();
		wp_set_current_user( self::user_of( $cart ) );
		try {
			return $step();
		} finally {
			wp_set_current_user( $previous );
		}
	}

	/**
	 * WordPress user of the cart's customer, 0 for a visitor's cart.
	 *
	 * @param Cart $cart Cart.
	 */
	private static function user_of( Cart $cart ): int {
		$customer = (int) $cart->get( 'id_customer' ) > 0 ? Customer::find( (int) $cart->get( 'id_customer' ) ) : null;

		return null === $customer ? 0 : (int) $customer->get( 'id_user' );
	}

	/**
	 * What the cart page shows.
	 *
	 * @param int $id Cart.
	 * @return array<string,mixed>
	 */
	private function view_data( int $id ): array {
		$cart = Cart::find( $id );
		if ( null === $cart ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$services = OrderAdmin::services( $this->config );
		$order    = $services->orders->find_by_cart( $id );
		$data     = array(
			'cart'      => $cart,
			'customer'  => Customer::find( (int) $cart->get( 'id_customer' ) ),
			'order'     => $order,
			'notice'    => OrderAdmin::notice(),
			'errors'    => $this->take_errors(),
			'lines'     => array(),
			'totals'    => null,
			'carriers'  => array(),
			'addresses' => array(),
			'states'    => OrderState::options(),
			'delivery'  => OrderPresenter::address_lines( Address::find( (int) $cart->get( 'id_address_delivery' ) ) ),
			'invoice'   => OrderPresenter::address_lines( Address::find( (int) $cart->get( 'id_address_invoice' ) ) ),
		);
		if ( null !== $order ) {
			$data['lines'] = $this->ordered_lines( $id );
			return $data;
		}

		return $this->priced( $cart, $data );
	}

	/**
	 * Adds the priced lines, totals, carriers and the customer's addresses of a cart not ordered yet.
	 *
	 * @param Cart                $cart Cart.
	 * @param array<string,mixed> $data Page data.
	 * @return array<string,mixed>
	 */
	private function priced( Cart $cart, array $data ): array {
		$service = $this->service( $cart );
		$orders  = OrderAdmin::services( $this->config )->orders;
		try {
			$data['lines']    = $this->as_customer( $cart, static fn(): array => $service->lines() );
			$data['carriers'] = $this->as_customer( $cart, static fn(): array => $service->available_carriers() );
			$data['totals']   = $orders->totals_for( $cart );
		} catch ( Throwable $e ) {
			OrderAdmin::log( 'Pricing cart ' . $cart->id() . ' failed: ' . $e->getMessage() );
			$data['errors'][] = __( 'The prices of this cart could not be worked out.', 'bs-store' );
		}
		foreach ( (int) $cart->get( 'id_customer' ) > 0 ? Address::paginate(
			array(
				'where'    => array( 'id_customer' => (int) $cart->get( 'id_customer' ) ),
				'per_page' => 100,
			)
		)['rows'] : array() as $address ) {
			$data['addresses'][ $address->id() ] = $address->get( 'alias' ) . ': ' . implode( ', ', OrderPresenter::address_lines( $address ) );
		}

		return $data;
	}

	/**
	 * Lines of an ordered cart (names and quantities; the prices are on the order).
	 *
	 * @param int $id_cart Cart.
	 * @return array<int,array<string,mixed>>
	 */
	private function ordered_lines( int $id_cart ): array {
		global $wpdb;
		$rows   = CartProduct::lines( $id_cart );
		$labels = array_column( ( new ProductRepository( $wpdb ) )->labels( array_column( $rows, 'id_product' ) ), 'name', 'id' );

		return array_map(
			static fn( array $row ): array => array(
				'name'                 => (string) ( $labels[ $row['id_product'] ] ?? '#' . $row['id_product'] ),
				'attributes'           => $row['id_product_attribute'] > 0 ? '#' . $row['id_product_attribute'] : '',
				'quantity'             => $row['quantity'],
				'unit_price_formatted' => '',
				'total_formatted'      => '',
			),
			$rows
		);
	}

	/**
	 * One page of the cart list with display values.
	 *
	 * @param string $ordered yes | no | '' (all).
	 * @param int    $paged   Page.
	 * @return array<string,mixed>
	 */
	private function list_data( string $ordered, int $paged ): array {
		global $wpdb;
		$p     = $wpdb->prefix . 'bs_store_';
		$where = match ( $ordered ) {
			'yes'   => 'o.id_order IS NOT NULL',
			'no'    => 'o.id_order IS NULL',
			default => '1 = 1',
		};
		$from = "FROM %i c LEFT JOIN %i o ON o.id_cart = c.id_cart LEFT JOIN %i cu ON cu.id_customer = c.id_customer LEFT JOIN %i ca ON ca.id_carrier = c.id_carrier WHERE {$where}";
		$args = array( $p . 'cart', $p . 'orders', $p . 'customer', $p . 'carrier' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $from holds only %i placeholders and fixed text.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", ...$args ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom tables; $from holds four %i placeholders the sniff cannot see.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.id_cart, c.id_customer, c.date_upd, o.id_order, o.total_paid_tax_incl, o.id_currency, cu.firstname, cu.lastname, ca.name AS carrier {$from} ORDER BY c.id_cart DESC LIMIT %d OFFSET %d", ...array_merge( $args, array( self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ) ) ), ARRAY_A );

		return array(
			'rows'    => array_map( fn( array $row ): array => $this->list_row( $row ), is_array( $rows ) ? $rows : array() ),
			'ordered' => $ordered,
			'paged'   => $paged,
			'pages'   => (int) ceil( $total / self::PER_PAGE ),
		);
	}

	/**
	 * Display values of one cart in the list; an open cart's total is priced as its customer would pay it.
	 *
	 * @param array<string,mixed> $row Query row.
	 * @return array<string,mixed>
	 */
	private function list_row( array $row ): array {
		$id    = (int) $row['id_cart'];
		$total = '';
		if ( null !== $row['id_order'] ) {
			$total = OrderPresenter::money( (float) $row['total_paid_tax_incl'], (int) $row['id_currency'] );
		} else {
			$cart = Cart::find( $id );
			try {
				$total = null === $cart ? '' : OrderPresenter::money( (float) OrderAdmin::services( $this->config )->orders->totals_for( $cart )['paid_incl'], (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) );
			} catch ( Throwable $e ) {
				OrderAdmin::log( 'Pricing cart ' . $id . ' for the list failed: ' . $e->getMessage() );
			}
		}

		return array(
			'id'           => $id,
			'url'          => self::url( array( 'id' => $id ) ),
			'customer'     => (int) $row['id_customer'] > 0 ? CustomerService::list_name( (string) $row['firstname'], (string) $row['lastname'], '0' !== $this->config->get( 'BS_CUSTOMER_FULL_FIRSTNAME', '1' ) ) : __( 'Visitor', 'bs-store' ),
			'customer_url' => (int) $row['id_customer'] > 0 ? CustomerViewPage::url( (int) $row['id_customer'] ) : '',
			'total'        => $total,
			'carrier'      => (string) ( $row['carrier'] ?? '' ),
			'date'         => (string) $row['date_upd'],
			'order_url'    => null === $row['id_order'] ? '' : OrderAdmin::order_url( (int) $row['id_order'] ),
		);
	}

	/**
	 * Keeps error messages for the next page of this user (an option: transients do not survive on every host).
	 *
	 * @param string[] $errors Messages.
	 */
	private function keep_errors( array $errors ): void {
		if ( array() !== $errors ) {
			update_option( $this->errors_option(), array_values( array_map( 'strval', $errors ) ), false );
		}
	}

	/**
	 * Error messages kept for this user, once.
	 *
	 * @return string[]
	 */
	private function take_errors(): array {
		$errors = get_option( $this->errors_option() );
		if ( ! is_array( $errors ) ) {
			return array();
		}
		delete_option( $this->errors_option() );

		return array_map( 'strval', $errors );
	}

	/**
	 * Option holding the current user's error messages.
	 */
	private function errors_option(): string {
		return 'bs_store_cart_errors_' . get_current_user_id();
	}
}
