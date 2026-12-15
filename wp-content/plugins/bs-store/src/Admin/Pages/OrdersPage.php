<?php
/**
 * Orders → Orders: the order list (filters, sorting, bulk status change) and the page of one order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderCarrier;
use BlazingSun\Store\Model\OrderHistory;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\OrderMessage;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Service\AdminKpis;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\OrderList;
use BlazingSun\Store\Service\OrderMath;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\CustomizationService;
use BlazingSun\Store\Service\CartRules;
use BlazingSun\Store\Service\ProductRepository;

/**
 * The form handlers are in OrderActions.
 */
final class OrdersPage implements CustomScreenInterface {

	public const SLUG      = 'bs-store-orders';
	private const PER_PAGE = 50;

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
		( new OrderActions( $this->config ) )->register();
	}

	/**
	 * Prints the list, or one order when the address names one.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$id    = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$order = $id > 0 ? Order::find( $id ) : null;
		if ( $id > 0 && null === $order ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$notice = OrderAdmin::notice();
		$flash  = OrderAdmin::take_flash();
		if ( '' !== $flash ) {
			$notice = array(
				'type' => 'error',
				'text' => $flash,
			);
		}
		if ( null === $order ) {
			$bs_store = $this->list_data() + array( 'notice' => $notice );
			require dirname( $this->plugin_file ) . '/templates/admin/orders.php';
			return;
		}
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_script_module( 'bs-store-order-page', plugins_url( 'assets/js/admin/order-page.js', $this->plugin_file ), array(), $version );
		$bs_store = $this->order_data( $order ) + array( 'notice' => $notice );
		require dirname( $this->plugin_file ) . '/templates/admin/order.php';
	}

	/**
	 * Filters, sorting and one page of the list.
	 *
	 * @return array<string,mixed>
	 */
	private function list_data(): array {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters; nothing is changed.
		$filters = array(
			'state'     => isset( $_GET['state'] ) ? absint( wp_unslash( $_GET['state'] ) ) : 0,
			'from'      => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'        => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
			'customer'  => isset( $_GET['customer'] ) ? sanitize_text_field( wp_unslash( $_GET['customer'] ) ) : '',
			'reference' => isset( $_GET['reference'] ) ? sanitize_text_field( wp_unslash( $_GET['reference'] ) ) : '',
		);
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$page = ( new OrderList( $wpdb ) )->page( $filters, $orderby, $order, $paged, self::PER_PAGE );

		return array(
			'filters' => $filters,
			'orderby' => $orderby,
			'order'   => 'asc' === $order ? 'asc' : 'desc',
			'paged'   => $paged,
			'pages'   => (int) ceil( $page['total'] / self::PER_PAGE ),
			'total'   => $page['total'],
			'rows'    => $this->list_names( $page['rows'] ),
			'states'  => $this->states(),
			'kpis'    => AdminKpis::for_site()->orders(),
		);
	}

	/**
	 * Customer names as BS_CUSTOMER_FULL_FIRSTNAME asks ("John Doe" or "J. Doe").
	 *
	 * @param array<int,array<string,mixed>> $rows Order rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function list_names( array $rows ): array {
		$full = '0' !== $this->config->get( 'BS_CUSTOMER_FULL_FIRSTNAME', '1' );
		foreach ( $rows as $key => $row ) {
			$rows[ $key ]['customer_name'] = CustomerService::list_name( (string) ( $row['firstname'] ?? '' ), (string) ( $row['lastname'] ?? '' ), $full );
		}

		return $rows;
	}

	/**
	 * Everything the order page shows.
	 *
	 * @param Order $order Order.
	 * @return array<string,mixed>
	 */
	private function order_data( Order $order ): array {
		$services = OrderAdmin::services( $this->config );
		$currency = (int) $order->get( 'id_currency' );
		$paid     = (float) $order->get( 'total_paid_real' );

		return array(
			'order'      => $order,
			'neighbours' => $this->neighbours( $order->id() ),
			'view'       => OrderPresenter::present( $order ),
			'states'     => $this->states(),
			'history'    => $this->history( $order ),
			'customer'   => $this->customer_box( $order ),
			'payments'   => $services->order_payments->for_order( $order ),
			'rest'       => OrderMath::rest_to_pay( (float) $order->get( 'total_paid_tax_incl' ), $paid, OrderPresenter::precision( $currency ) ),
			'carrier'    => $this->carrier_box( $order ),
			'invoices'   => OrderInvoice::paginate( array( 'where' => array( 'id_order' => $order->id() ) ) )['rows'],
			'slips'      => OrderSlip::paginate( array( 'where' => array( 'id_order' => $order->id() ) ) )['rows'],
			'addresses'  => $this->addresses( $order ),
			'lines'      => $this->lines( $order ),
			'discounts'  => $services->editor->discounts( $order ),
			'ship_left'  => $services->slips->shipping_left( $order ),
			'messages'   => $services->messages->messages( $order, true ),
			'predefined' => OrderMessage::paginate( array( 'per_page' => 200 ) )['rows'],
			'invoicing'  => '1' === $this->config->get( 'BS_INVOICE', '1' ),
			'prefixes'   => array(
				'invoice'  => (string) $this->config->get( 'BS_INVOICE_PREFIX', '#IN' ),
				'delivery' => (string) $this->config->get( 'BS_DELIVERY_PREFIX', '#DE' ),
				'slip'     => (string) $this->config->get( 'BS_CREDIT_SLIP_PREFIX', '#CS' ),
			),
		);
	}

	/**
	 * Ids of the orders before and after this one (0 when there is none), for the page's previous / next buttons.
	 *
	 * @param int $id_order Order id.
	 * @return array{previous:int,next:int}
	 */
	private function neighbours( int $id_order ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'bs_store_orders';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table; two indexed lookups for one page view.
		$previous = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id_order) FROM %i WHERE id_order < %d', $table, $id_order ) );
		$next     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id_order) FROM %i WHERE id_order > %d', $table, $id_order ) );
		// phpcs:enable

		return array(
			'previous' => $previous,
			'next'     => $next,
		);
	}

	/**
	 * Statuses by id, with name and colour.
	 *
	 * @return array<int,array{name:string,color:string}>
	 */
	private function states(): array {
		$states = array();
		foreach ( OrderState::paginate(
			array(
				'per_page' => 200,
				'orderby'  => 'name',
			)
		)['rows'] as $state ) {
			$states[ $state->id() ] = array(
				'name'  => (string) $state->get( 'name' ),
				'color' => (string) sanitize_hex_color( (string) $state->get( 'color' ) ),
			);
		}

		return $states;
	}

	/**
	 * Status history, newest first, with who made each change.
	 *
	 * @param Order $order Order.
	 * @return array<int,array{state:int,who:string,date:string}>
	 */
	private function history( Order $order ): array {
		$rows = array();
		foreach ( OrderHistory::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'orderby'  => 'id_order_history',
				'order'    => 'DESC',
				'per_page' => 200,
			)
		)['rows'] as $row ) {
			$user   = (int) $row->get( 'id_employee' ) > 0 ? get_userdata( (int) $row->get( 'id_employee' ) ) : false;
			$rows[] = array(
				'state' => (int) $row->get( 'id_order_state' ),
				'who'   => false !== $user ? $user->display_name : '',
				'date'  => (string) $row->get( 'date_add' ),
			);
		}

		return $rows;
	}

	/**
	 * Customer, number of valid orders and what they spent (in the default currency).
	 *
	 * @param Order $order Order.
	 * @return array{customer:Customer|null,orders:int,spent:float}
	 */
	private function customer_box( Order $order ): array {
		global $wpdb;
		$customer = Customer::find( (int) $order->get( 'id_customer' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS orders, COALESCE(SUM(total_paid_real / IF(conversion_rate > 0, conversion_rate, 1)), 0) AS spent FROM %i WHERE id_customer = %d AND valid = 1', Order::table(), (int) $order->get( 'id_customer' ) ), ARRAY_A );

		return array(
			'customer' => $customer,
			'orders'   => (int) ( $row['orders'] ?? 0 ),
			'spent'    => (float) ( $row['spent'] ?? 0 ),
		);
	}

	/**
	 * Carrier row of the order and the carrier's name.
	 *
	 * @param Order $order Order.
	 * @return array{row:OrderCarrier|null,name:string}
	 */
	private function carrier_box( Order $order ): array {
		$row     = OrderCarrier::paginate(
			array(
				'where'   => array( 'id_order' => $order->id() ),
				'orderby' => 'id_order_carrier',
				'order'   => 'DESC',
			)
		)['rows'][0] ?? null;
		$carrier = Carrier::find( (int) $order->get( 'id_carrier' ) );

		return array(
			'row'  => $row,
			'name' => null === $carrier ? '' : (string) $carrier->get( 'name' ),
		);
	}

	/**
	 * The customer's addresses, id => one-line label, for the change-address forms.
	 *
	 * @param Order $order Order.
	 * @return array<int,string>
	 */
	private function addresses( Order $order ): array {
		$options = array();
		foreach ( Address::paginate(
			array(
				'where'    => array( 'id_customer' => (int) $order->get( 'id_customer' ) ),
				'per_page' => 100,
			)
		)['rows'] as $address ) {
			$options[ $address->id() ] = trim( $address->get( 'alias' ) . ': ' . implode( ', ', OrderPresenter::address_lines( $address ) ), ': ' );
		}

		return $options;
	}

	/**
	 * Lines with their image and the quantity in stock now.
	 *
	 * @param Order $order Order.
	 * @return array<int,array{detail:\BlazingSun\Store\Model\OrderDetail,image:string,stock:int}>
	 */
	private function lines( Order $order ): array {
		global $wpdb;
		$services   = OrderAdmin::services( $this->config );
		$repository = new ProductRepository( $wpdb );
		$lines      = array();
		$custom     = ( new CustomizationService( $wpdb ) )->for_cart( (int) $order->get( 'id_cart' ) );
		foreach ( $services->states->details( $order ) as $detail ) {
			$image   = $repository->cover_attachment_id( (int) $detail->get( 'product_id' ) );
			$lines[] = array(
				'detail'         => $detail,
				'image'          => (string) ( StoreImages::current()->src( $image, 'small' )['url'] ?? '' ),
				'stock'          => $services->stock_service->quantity( (int) $detail->get( 'product_id' ), (int) $detail->get( 'product_attribute_id' ) ),
				'customizations' => $custom[ CartRules::line_key( (int) $detail->get( 'product_id' ), (int) $detail->get( 'product_attribute_id' ) ) ] ?? array(),
			);
		}

		return $lines;
	}
}
