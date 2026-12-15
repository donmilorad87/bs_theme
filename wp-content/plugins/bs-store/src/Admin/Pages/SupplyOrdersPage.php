<?php
/**
 * Supply Orders: the list, the editor (supplier, warehouse, currency, delivery date, product lines), state changes and receiving goods.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Supplier;
use BlazingSun\Store\Model\SupplyOrder;
use BlazingSun\Store\Model\SupplyOrderDetail;
use BlazingSun\Store\Model\SupplyOrderState;
use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StockReports;
use BlazingSun\Store\Service\SupplyOrderService;

/**
 * Supply orders page. Supply order templates (thirty bees' "is_template") are left out.
 */
final class SupplyOrdersPage implements CustomScreenInterface {

	private const SLUG     = 'bs-store-supply-orders';
	private const PER_PAGE = 50;
	private const NONCE    = 'bs_store_supply_order';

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
	 * Adds the save, state and receipt handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_supply_order_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_supply_order_state', array( $this, 'handle_state' ) );
		add_action( 'admin_post_bs_store_supply_order_receive', array( $this, 'handle_receive' ) );
	}

	/**
	 * Saves the order head and its lines (only while the order's state allows changes).
	 */
	public function handle_save(): void {
		$order = $this->guarded_order( true );
		if ( 0 !== $order->id() && ! $this->editable( $order ) ) {
			$this->back( $order->id(), 'failed' );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guarded_order().
		$text = static fn( string $key ): string => isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		// phpcs:enable
		$supplier = Supplier::find( absint( $text( 'id_supplier' ) ) );
		$date     = $text( 'date_delivery_expected' );
		$order->set( 'id_supplier', null === $supplier ? 0 : $supplier->id() );
		$order->set( 'supplier_name', null === $supplier ? '' : (string) $supplier->get( 'name' ) );
		$order->set( 'id_warehouse', absint( $text( 'id_warehouse' ) ) );
		$order->set( 'id_currency', absint( $text( 'id_currency' ) ) );
		$order->set( 'id_ref_currency', (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) );
		$order->set( 'reference', $text( 'reference' ) );
		$order->set( 'date_delivery_expected', 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '' );
		$order->set( 'discount_rate', max( 0.0, min( 100.0, (float) str_replace( ',', '.', $text( 'discount_rate' ) ) ) ) );
		if ( 0 === $order->id() ) {
			$order->set( 'id_supply_order_state', 1 );
		}
		$is_new = 0 === $order->id();
		if ( null === Warehouse::find( (int) $order->get( 'id_warehouse' ) ) || ! $order->save() ) {
			$this->back( $order->id(), 'failed', $is_new ? 'new' : 'edit' );
		}
		$done = ! $is_new || $this->service()->history( $order );
		$done = $this->save_lines( $order ) && $done;
		$done = $this->service()->recalculate( $order ) && $done;
		$this->back( $order->id(), $done ? 'saved' : 'failed', 'edit' );
	}

	/**
	 * Moves an order to another state.
	 */
	public function handle_state(): void {
		$order = $this->guarded_order( false );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guarded_order().
		$state  = isset( $_POST['id_supply_order_state'] ) ? absint( wp_unslash( $_POST['id_supply_order_state'] ) ) : 0;
		$result = $this->service()->change_state( $order, $state );
		$this->back( $order->id(), '' === $result ? 'saved' : $result );
	}

	/**
	 * Receives goods, in full or in part.
	 */
	public function handle_receive(): void {
		$order      = $this->guarded_order( false );
		$raw        = isset( $_POST['received'] ) && is_array( $_POST['received'] ) ? wp_unslash( $_POST['received'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in guarded_order(); every key and value goes through absint() below.
		$quantities = array();
		foreach ( $raw as $detail_id => $quantity ) {
			$quantities[ absint( $detail_id ) ] = absint( $quantity );
		}
		$quantities = array_filter( $quantities );
		$done       = array() !== $quantities && $this->service()->receive( $order, $quantities );
		$this->back( $order->id(), $done ? 'received' : 'failed' );
	}

	/**
	 * Prints the list or one order.
	 */
	public function render(): void {
		if ( StockManagementPage::off_notice( $this->config, $this->plugin_file, __( 'Supply Orders', 'bs-store' ) ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$code   = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		// phpcs:enable
		$order = 'new' === $action ? new SupplyOrder() : ( 'edit' === $action ? SupplyOrder::find( $id ) : null );
		$base  = array(
			'slug'   => self::SLUG,
			'nonce'  => self::NONCE,
			'notice' => $this->notice( $code ),
			'states' => SupplyOrderState::paginate( array( 'per_page' => 100 ) )['rows'],
		);
		if ( null === $order ) {
			$page     = SupplyOrder::paginate(
				array(
					'orderby'  => 'id_supply_order',
					'order'    => 'DESC',
					'per_page' => self::PER_PAGE,
					'paged'    => $paged,
				)
			);
			$bs_store = $base + array(
				'view'       => 'list',
				'rows'       => $page['rows'],
				'pages'      => (int) ceil( $page['total'] / self::PER_PAGE ),
				'paged'      => $paged,
				'warehouses' => Warehouse::options( 'name' ),
			);
		} else {
			$bs_store = $base + $this->editor( $order );
		}
		require dirname( $this->plugin_file ) . '/templates/admin/supply-orders.php';
	}

	/**
	 * Data of the order view.
	 *
	 * @param SupplyOrder $order Order (new or saved).
	 * @return array<string,mixed>
	 */
	private function editor( SupplyOrder $order ): array {
		global $wpdb;
		$service = $this->service();
		$state   = 0 === $order->id() ? null : SupplyOrderState::find( (int) $order->get( 'id_supply_order_state' ) );
		$choices = array();
		foreach ( ( new StockReports( $wpdb ) )->products( '', 1, 500 )['rows'] as $row ) {
			// shortcut: the first 500 products that use warehouses; upgrade to a search box once catalogs grow past that.
			$choices[ $row['id_product'] . ':' . $row['id_product_attribute'] ] = $row['name'] . ( '' !== (string) $row['combination'] ? ' — ' . $row['combination'] : '' ) . ( '' !== $row['reference'] ? ' (' . $row['reference'] . ')' : '' );
		}

		return array(
			'view'       => 'edit',
			'order'      => $order,
			'lines'      => $service->details( $order ),
			'editable'   => 0 === $order->id() || $this->editable( $order ),
			'receivable' => null !== $state && ( 1 === (int) $state->get( 'pending_receipt' ) || 1 === (int) $state->get( 'receipt_state' ) ),
			'state'      => $state,
			'next'       => array_intersect_key( SupplyOrderState::options( 'name' ), array_flip( SupplyOrderService::next_state_ids( (int) $order->get( 'id_supply_order_state' ) ) ) ),
			'suppliers'  => Supplier::options( 'name' ),
			'warehouses' => Warehouse::options( 'name' ),
			'currencies' => Currency::options( 'name' ),
			'products'   => $choices,
		);
	}

	/**
	 * Saves the posted lines: changes, removals and one new line.
	 *
	 * @param SupplyOrder $order Saved order.
	 */
	private function save_lines( SupplyOrder $order ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guarded_order().
		$lines = isset( $_POST['lines'] ) && is_array( $_POST['lines'] ) ? wp_unslash( $_POST['lines'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cast below.
		$new   = isset( $_POST['new_product'] ) ? sanitize_text_field( wp_unslash( $_POST['new_product'] ) ) : '';
		// phpcs:enable
		$done     = true;
		$currency = Currency::find( (int) $order->get( 'id_currency' ) );
		foreach ( $this->service()->details( $order ) as $detail ) {
			$posted = is_array( $lines[ $detail->id() ] ?? null ) ? $lines[ $detail->id() ] : null;
			if ( null === $posted ) {
				continue;
			}
			if ( ! empty( $posted['remove'] ) ) {
				$done = $detail->delete() && $done;
				continue;
			}
			$this->fill_line( $detail, $posted );
			$done = $detail->save() && $done;
		}
		if ( 1 === preg_match( '/^(\d+):(\d+)$/', $new, $ids ) ) {
			$done = $this->add_line( $order, (int) $ids[1], (int) $ids[2], null === $currency ? 1.0 : (float) $currency->get( 'conversion_rate' ) ) && $done;
		}

		return $done;
	}

	/**
	 * Copies the posted numbers of a line.
	 *
	 * @param SupplyOrderDetail   $detail Line.
	 * @param array<string,mixed> $posted Posted values: quantity, unit_price_te, discount_rate, tax_rate.
	 */
	private function fill_line( SupplyOrderDetail $detail, array $posted ): void {
		$number = static fn( string $key ): float => max( 0.0, (float) str_replace( ',', '.', sanitize_text_field( (string) ( $posted[ $key ] ?? '0' ) ) ) );
		$detail->set( 'quantity_expected', max( 1, absint( $posted['quantity'] ?? 1 ) ) );
		$detail->set( 'unit_price_te', $number( 'unit_price_te' ) );
		$detail->set( 'discount_rate', min( 100.0, $number( 'discount_rate' ) ) );
		$detail->set( 'tax_rate', $number( 'tax_rate' ) );
	}

	/**
	 * Adds a product line at the product's purchase price.
	 *
	 * @param SupplyOrder $order         Order.
	 * @param int         $id_product    Product.
	 * @param int         $id_attribute  Combination.
	 * @param float       $exchange_rate Rate of the order currency.
	 */
	private function add_line( SupplyOrder $order, int $id_product, int $id_attribute, float $exchange_rate ): bool {
		global $wpdb;
		$info = ( new StockReports( $wpdb ) )->product( $id_product, $id_attribute );
		if ( null === $info ) {
			return false;
		}
		$name = (string) $info['name'] . ( '' !== (string) $info['combination'] ? ' — ' . $info['combination'] : '' );

		return ( new SupplyOrderDetail(
			array(
				'id_supply_order'      => $order->id(),
				'id_currency'          => (int) $order->get( 'id_currency' ),
				'id_product'           => $id_product,
				'id_product_attribute' => $id_attribute,
				'reference'            => (string) $info['reference'],
				'name'                 => mb_substr( $name, 0, 128 ),
				'exchange_rate'        => $exchange_rate,
				'unit_price_te'        => (float) $info['wholesale_price'],
				'quantity_expected'    => 1,
			)
		) )->save();
	}

	/**
	 * Whether the order's state still allows changes.
	 *
	 * @param SupplyOrder $order Order.
	 */
	private function editable( SupplyOrder $order ): bool {
		$state = SupplyOrderState::find( (int) $order->get( 'id_supply_order_state' ) );

		return null !== $state && 1 === (int) $state->get( 'editable' );
	}

	/**
	 * Checks permission and nonce, then loads the posted order.
	 *
	 * @param bool $allow_new Whether id 0 means a new order.
	 */
	private function guarded_order( bool $allow_new ): SupplyOrder {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the line above.
		$id    = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$order = 0 === $id && $allow_new ? new SupplyOrder() : SupplyOrder::find( $id );
		if ( null === $order ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return $order;
	}

	/**
	 * Supply order service for this request.
	 */
	private function service(): SupplyOrderService {
		list( $manager, $stock ) = StockManagementPage::services( $this->config );

		return new SupplyOrderService( $this->config, $manager, $stock );
	}

	/**
	 * Redirects to the order (or the new-order form) with a notice code.
	 *
	 * @param int    $id     Order id.
	 * @param string $code   Notice code.
	 * @param string $action edit | new.
	 */
	private function back( int $id, string $code, string $action = 'edit' ): never {
		$args = array(
			'page'            => self::SLUG,
			'action'          => 0 === $id ? 'new' : $action,
			'bs_store_notice' => $code,
		);
		wp_safe_redirect( add_query_arg( $args + ( $id > 0 ? array( 'id' => $id ) : array() ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Notice for a code.
	 *
	 * @param string $code Notice code.
	 * @return array{type:string,text:string}|null
	 */
	private function notice( string $code ): ?array {
		$texts = array(
			'saved'       => array( 'success', __( 'Saved.', 'bs-store' ) ),
			'received'    => array( 'success', __( 'Goods received and added to the warehouse.', 'bs-store' ) ),
			'failed'      => array( 'error', __( 'Not saved. Check that a supplier, warehouse, currency and reference are filled in, and that the quantities are above 0.', 'bs-store' ) ),
			'not_allowed' => array( 'error', __( 'The order cannot move to that state from its current one.', 'bs-store' ) ),
			'no_products' => array( 'error', __( 'Add at least one product before moving the order on.', 'bs-store' ) ),
		);

		return isset( $texts[ $code ] ) ? array(
			'type' => $texts[ $code ][0],
			'text' => $texts[ $code ][1],
		) : null;
	}
}
