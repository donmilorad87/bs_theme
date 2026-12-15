<?php
/**
 * The page of one customer: personal data, groups, orders, carts, addresses, vouchers, messages and the private note.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\CustomerThread;
use BlazingSun\Store\Model\Gender;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\ObjectModel;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;

/**
 * Hidden screen (no menu entry), opened from the customers list, an order or a cart: ?page=bs-store-customer-view&id=N.
 */
final class CustomerViewPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-customer-view';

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
	 * Address of a customer's page.
	 *
	 * @param int $id_customer Customer.
	 */
	public static function url( int $id_customer ): string {
		return OrderAdmin::url( self::SLUG, array( 'id' => $id_customer ) );
	}

	/**
	 * Note handler and the "View" link in the customers list.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_customer_note', array( $this, 'handle_note' ) );
		add_filter( 'bs_store_row_actions', array( $this, 'row_actions' ), 10, 3 );
	}

	/**
	 * Adds "View" to a row of the customers list.
	 *
	 * @param array<string,string> $actions Row action links.
	 * @param ObjectModel          $item    Row.
	 * @param CrudScreen           $screen  List screen.
	 * @return array<string,string>
	 */
	public function row_actions( array $actions, ObjectModel $item, CrudScreen $screen ): array {
		if ( 'bs-store-customers' !== $screen->slug ) {
			return $actions;
		}

		return array( 'view' => sprintf( '<a href="%s">%s</a>', esc_url( self::url( $item->id() ) ), esc_html__( 'View', 'bs-store' ) ) ) + $actions;
	}

	/**
	 * Prints the customer's page.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$id       = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$customer = $id > 0 ? Customer::find( $id ) : null;
		if ( null === $customer ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$where    = array( 'where' => array( 'id_customer' => $id ) );
		$orders   = Order::paginate(
			$where + array(
				'orderby'  => 'id_order',
				'order'    => 'DESC',
				// shortcut: the newest 200 orders; add paging when a customer can have more.
				'per_page' => 200,
			)
		)['rows'];
		$bs_store = array(
			'customer'  => $customer,
			'notice'    => OrderAdmin::notice(),
			'b2b'       => '1' === $this->config->get( 'BS_B2B_ENABLE', '0' ),
			'gender'    => Gender::options()[ (int) $customer->get( 'id_gender' ) ] ?? '',
			'groups'    => array_intersect_key( Group::options(), array_flip( Association::ids( 'customer_group', 'id_customer', $id, 'id_group' ) ) ),
			'orders'    => $orders,
			'states'    => OrderState::options(),
			'colors'    => OrderState::options( 'color' ),
			'totals'    => self::order_totals( $orders, (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) ),
			'carts'     => Cart::paginate(
				$where + array(
					'orderby'  => 'id_cart',
					'order'    => 'DESC',
					'per_page' => 50,
				)
			)['rows'],
			'addresses' => Address::paginate( $where + array( 'per_page' => 100 ) )['rows'],
			'vouchers'  => CartRule::paginate( $where + array( 'per_page' => 100 ) )['rows'],
			'threads'   => CustomerThread::paginate(
				$where + array(
					'orderby'  => 'date_upd',
					'order'    => 'DESC',
					'per_page' => 50,
				)
			)['rows'],
		);
		require dirname( $this->plugin_file ) . '/templates/admin/customer-view.php';
	}

	/**
	 * Saves the private note.
	 */
	public function handle_note(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by guard() with the customer id in the action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( self::SLUG . '-' . $id );
		$customer = Customer::find( $id );
		if ( null === $customer ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$customer->set( 'note', isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '' );
		$done = $customer->save();
		if ( ! $done ) {
			OrderAdmin::log( 'Saving the note of customer ' . $id . ' failed.' );
		}
		OrderAdmin::redirect( self::url( $id ), $done ? 'saved' : 'failed' );
	}

	/**
	 * Count and amount of the valid and the other orders, as display text.
	 *
	 * @param Order[] $orders   Orders.
	 * @param int     $currency Shop's default currency.
	 * @return array{valid_count:int,valid_total:string,other_count:int,other_total:string}
	 */
	private static function order_totals( array $orders, int $currency ): array {
		$sums   = array(
			'valid' => 0.0,
			'other' => 0.0,
		);
		$counts = array(
			'valid' => 0,
			'other' => 0,
		);
		foreach ( $orders as $order ) {
			$kind = 1 === (int) $order->get( 'valid' ) ? 'valid' : 'other';
			// Amounts in the shop's default currency, as thirty bees adds them up.
			$sums[ $kind ] += (float) $order->get( 'total_paid_tax_incl' ) / max( 0.000001, (float) $order->get( 'conversion_rate' ) );
			++$counts[ $kind ];
		}

		return array(
			'valid_count' => $counts['valid'],
			'valid_total' => OrderPresenter::money( $sums['valid'], $currency ),
			'other_count' => $counts['other'],
			'other_total' => OrderPresenter::money( $sums['other'], $currency ),
		);
	}
}
