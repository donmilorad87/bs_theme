<?php
/**
 * Changes the status of an order and does what the status asks: stock, invoice, delivery slip, payment, email.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Carrier;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderHistory;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Model\StockMvt;
use BlazingSun\Store\Model\Stock;
use BlazingSun\Store\Model\Warehouse;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * The decision is OrderTransition's; this class carries it out. Database changes run in one transaction with the
 * order row locked, so two changes at the same moment cannot both take the stock. Warehouse moves (they open their
 * own transaction), emails and the bs_store_order_state_changed action follow after the commit.
 */
final class OrderStateService {

	/**
	 * Constructor.
	 *
	 * @param wpdb                $db       WordPress database object.
	 * @param Configuration       $config   Store settings.
	 * @param StockService        $stock    Quantities for sale.
	 * @param StockManager        $manager  Warehouse stock.
	 * @param OrderPaymentService $payments Payments.
	 * @param OrderMailer         $mailer   Emails.
	 * @param OrderTaxes          $taxes    Tax names for invoice tax rows.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly StockService $stock,
		private readonly StockManager $manager,
		private readonly OrderPaymentService $payments,
		private readonly OrderMailer $mailer,
		private readonly OrderTaxes $taxes
	) {}

	/**
	 * Gives an order a new status. Setting the status it already has changes nothing.
	 *
	 * @param Order $order          Order (reload it afterwards: the stored row changed).
	 * @param int   $id_order_state New status.
	 * @param int   $id_employee    WordPress user who changes it, 0 for the store itself.
	 * @throws RuntimeException When the status does not exist or the change could not be saved (nothing is changed then).
	 */
	public function change( Order $order, int $id_order_state, int $id_employee = 0 ): void {
		$state = self::state_or_fail( $id_order_state );
		try {
			$applied = Transaction::run( $this->db, fn(): array => $this->apply( $order, $state, $id_employee ) );
		} catch ( Throwable $e ) {
			self::log( 'Changing order ' . $order->id() . ' to status ' . $id_order_state . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'The order status could not be changed. Please try again.', 'bs-store' ), 0, $e );
		}
		$this->after( $applied );
	}

	/**
	 * The database part of a change; the caller runs it inside its transaction and calls after() once committed.
	 *
	 * @param Order      $order       Order.
	 * @param OrderState $state       New status.
	 * @param int        $id_employee WordPress user, 0 for the store.
	 * @return array{order:Order,old:OrderState|null,new:OrderState,effects:array<string,mixed>}
	 * @throws RuntimeException When a write fails.
	 */
	public function apply( Order $order, OrderState $state, int $id_employee ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- locks the order row until the transaction ends.
		$this->db->get_var( $this->db->prepare( 'SELECT id_order FROM %i WHERE id_order = %d FOR UPDATE', Order::table(), $order->id() ) );
		$fresh = Order::find( $order->id() ) ?? throw new RuntimeException( esc_html( 'Order ' . $order->id() . ' is gone.' ) );
		$old   = (int) $fresh->get( 'current_state' ) > 0 ? OrderState::find( (int) $fresh->get( 'current_state' ) ) : null;
		$prec  = OrderPresenter::precision( (int) $fresh->get( 'id_currency' ) );

		$effects = OrderTransition::effects(
			null === $old ? null : self::flags( $old ),
			self::flags( $state ),
			array(
				'stock_reserved'  => 1 === (int) $fresh->get( 'stock_reserved' ),
				'stock_shipped'   => 1 === (int) $fresh->get( 'stock_shipped' ),
				'invoice_number'  => (int) $fresh->get( 'invoice_number' ),
				'delivery_number' => (int) $fresh->get( 'delivery_number' ),
				'rest_to_pay'     => OrderMath::rest_to_pay( (float) $fresh->get( 'total_paid_tax_incl' ), (float) $fresh->get( 'total_paid_real' ), $prec ),
			),
			array( (int) $this->config->get( 'BS_OS_CANCELED', '5' ), (int) $this->config->get( 'BS_OS_ERROR', '7' ) )
		);
		$applied = array(
			'order'   => $fresh,
			'old'     => $old,
			'new'     => $state,
			'effects' => $effects,
		);
		if ( $effects['noop'] ) {
			return $applied;
		}
		$history = new OrderHistory(
			array(
				'id_order'       => $fresh->id(),
				'id_order_state' => $state->id(),
				'id_employee'    => $id_employee,
			)
		);
		self::must( $history->save(), 'history' );
		if ( 0 !== $effects['stock'] ) {
			$this->move_stock( $fresh, $effects['stock'] );
			$fresh->set( 'stock_reserved', $effects['stock'] < 0 ? 1 : 0 );
		}
		if ( '' !== $effects['warehouse'] ) {
			$fresh->set( 'stock_shipped', OrderTransition::WAREHOUSE_REMOVE === $effects['warehouse'] ? 1 : 0 );
		}
		if ( $effects['invoice'] && '1' === $this->config->get( 'BS_INVOICE', '1' ) ) {
			$this->create_invoice( $fresh );
		}
		if ( $effects['delivery_slip'] ) {
			$this->delivery_slip( $fresh );
		}
		$fresh->set( 'current_state', $state->id() );
		$fresh->set( 'valid', $effects['valid'] );
		if ( $effects['delivery_date'] ) {
			$fresh->set( 'delivery_date', current_time( 'mysql' ) );
		}
		self::must( $fresh->save(), 'order' );
		if ( $effects['payment'] ) {
			$rest = OrderMath::rest_to_pay( (float) $fresh->get( 'total_paid_tax_incl' ), (float) $fresh->get( 'total_paid_real' ), $prec );
			self::must( null !== $this->payments->add( $fresh, $rest, (string) $fresh->get( 'payment' ) ), 'payment' );
		}

		return $applied;
	}

	/**
	 * Makes the invoice of an order that has none yet (the "Generate invoice" button of the order page).
	 *
	 * @param Order $order Order; reload it afterwards.
	 * @throws RuntimeException When the order already has an invoice or it could not be saved.
	 */
	public function generate_invoice( Order $order ): void {
		try {
			Transaction::run(
				$this->db,
				function () use ( $order ): void {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- locks the order row until the transaction ends.
					$this->db->get_var( $this->db->prepare( 'SELECT id_order FROM %i WHERE id_order = %d FOR UPDATE', Order::table(), $order->id() ) );
					$fresh = Order::find( $order->id() ) ?? throw new RuntimeException( 'gone' );
					if ( (int) $fresh->get( 'invoice_number' ) > 0 ) {
						throw new RuntimeException( 'already invoiced' );
					}
					$this->create_invoice( $fresh );
					self::must( $fresh->save(), 'order' );
				}
			);
		} catch ( Throwable $e ) {
			self::log( 'Generating the invoice of order ' . $order->id() . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'The invoice could not be made. The order may already have one.', 'bs-store' ), 0, $e );
		}
	}

	/**
	 * What follows a committed change: warehouse moves, warehouse-based quantities, the status email, the action.
	 *
	 * @param array{order:Order,old:OrderState|null,new:OrderState,effects:array<string,mixed>} $applied What apply() returned.
	 */
	public function after( array $applied ): void {
		$order   = $applied['order'];
		$effects = $applied['effects'];
		if ( $effects['noop'] ) {
			return;
		}
		if ( '' !== $effects['warehouse'] ) {
			$this->move_warehouse( $order, $effects['warehouse'] );
		}
		if ( 0 !== $effects['stock'] || '' !== $effects['warehouse'] ) {
			// Warehouse-based quantities subtract the orders not shipped yet, so they change with every stock decision.
			foreach ( $this->details( $order ) as $detail ) {
				if ( $this->stock->depends_on_stock( (int) $detail->get( 'product_id' ) ) ) {
					$this->stock->synchronize( (int) $detail->get( 'product_id' ) );
				}
			}
		}
		if ( $effects['email'] ) {
			$this->mailer->state( $order, $applied['new'] );
		}
		do_action( 'bs_store_order_state_changed', $order, $applied['old'], $applied['new'] );
	}

	/**
	 * Lines of an order.
	 *
	 * @param Order $order Order.
	 * @return OrderDetail[]
	 */
	public function details( Order $order ): array {
		return OrderDetail::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => 1000,
			)
		)['rows'];
	}

	/**
	 * Takes (-1) or gives back (+1) the quantities of every line that is not stocked in warehouses.
	 *
	 * @param Order $order Order.
	 * @param int   $sign  -1 or +1.
	 */
	private function move_stock( Order $order, int $sign ): void {
		foreach ( $this->details( $order ) as $detail ) {
			$product  = (int) $detail->get( 'product_id' );
			$quantity = (int) $detail->get( 'product_quantity' ) - (int) $detail->get( 'product_quantity_reinjected' );
			if ( $quantity > 0 && ! $this->stock->depends_on_stock( $product ) ) {
				self::must( $this->stock->update_quantity( $product, (int) $detail->get( 'product_attribute_id' ), $sign * $quantity ), 'stock of product ' . $product );
			}
		}
	}

	/**
	 * Takes the lines out of their warehouse when shipped, or puts back what this order took when it is not shipped any more.
	 *
	 * @param Order  $order     Order.
	 * @param string $direction OrderTransition::WAREHOUSE_*.
	 */
	private function move_warehouse( Order $order, string $direction ): void {
		foreach ( $this->details( $order ) as $detail ) {
			$warehouse = (int) $detail->get( 'id_warehouse' ) > 0 ? Warehouse::find( (int) $detail->get( 'id_warehouse' ) ) : null;
			$product   = (int) $detail->get( 'product_id' );
			$attribute = (int) $detail->get( 'product_attribute_id' );
			if ( null === $warehouse ) {
				continue;
			}
			if ( OrderTransition::WAREHOUSE_REMOVE === $direction ) {
				$quantity = (int) $detail->get( 'product_quantity' ) - (int) $detail->get( 'product_quantity_refunded' ) - (int) $detail->get( 'product_quantity_return' );
				$removed  = $quantity > 0 ? $this->manager->remove_product( $product, $attribute, $warehouse, $quantity, (int) $this->config->get( 'BS_STOCK_CUSTOMER_ORDER_REASON', '3' ), true, $order->id() ) : array( true );
				if ( array() === $removed ) {
					self::log( 'Order ' . $order->id() . ': warehouse ' . $warehouse->id() . ' does not hold ' . $quantity . ' of product ' . $product . '; its stock was not lowered.' );
				}
				continue;
			}
			foreach ( $this->taken_from_warehouses( $order->id(), $product, $attribute ) as $row ) {
				$back = Warehouse::find( (int) $row['id_warehouse'] );
				if ( null === $back || ! $this->manager->add_product( $product, $attribute, $back, (int) $row['quantity'], (int) $this->config->get( 'BS_STOCK_MVT_INC_REASON_DEFAULT', '1' ), (float) $row['price_te'] ) ) {
					self::log( 'Order ' . $order->id() . ': putting product ' . $product . ' back into warehouse ' . (int) $row['id_warehouse'] . ' failed.' );
				}
			}
		}
	}

	/**
	 * What this order took out of the warehouses for a product, per warehouse and price, minus what it already put back.
	 *
	 * @param int $id_order             Order.
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @return array<int,array{id_warehouse:int,quantity:int,price_te:float}>
	 */
	private function taken_from_warehouses( int $id_order, int $id_product, int $id_product_attribute ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT s.id_warehouse, SUM(m.physical_quantity) AS quantity, m.price_te FROM %i m JOIN %i s ON s.id_stock = m.id_stock WHERE m.id_order = %d AND m.sign = -1 AND s.id_product = %d AND s.id_product_attribute = %d GROUP BY s.id_warehouse, m.price_te', StockMvt::table(), Stock::table(), $id_order, $id_product, $id_product_attribute ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Creates the invoice of an order with the next number, and attaches the lines, carrier, vouchers and payments to it.
	 *
	 * @param Order $order Order; invoice_number and invoice_date are set on it.
	 */
	private function create_invoice( Order $order ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; locks the numbers until the transaction ends.
		$max     = (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(MAX(number), 0) FROM %i FOR UPDATE', OrderInvoice::table() ) );
		$invoice = new OrderInvoice( $this->invoice_columns( $order ) + array( 'number' => OrderMath::next_number( $max, (int) $this->config->get( 'BS_INVOICE_START_NUMBER', '0' ) ) ) );
		self::must( $invoice->save(), 'invoice' );
		$p = $this->db->prefix . 'bs_store_';
		foreach ( array( 'order_detail', 'order_carrier', 'order_cart_rule' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
			self::must( false !== $this->db->query( $this->db->prepare( 'UPDATE %i SET id_order_invoice = %d WHERE id_order = %d AND id_order_invoice = 0', $p . $table, $invoice->id(), $order->id() ) ), $table );
		}
		self::must( $this->payments->link_all( $order, $invoice->id() ), 'invoice payments' );
		$this->invoice_taxes( $order, $invoice );
		$order->set( 'invoice_number', (int) $invoice->get( 'number' ) );
		$order->set( 'invoice_date', current_time( 'mysql' ) );
	}

	/**
	 * Columns of a new invoice: the order totals and the addresses as they are now.
	 *
	 * @param Order $order Order.
	 * @return array<string,mixed>
	 */
	private function invoice_columns( Order $order ): array {
		$shop = array_filter(
			array(
				(string) $this->config->get( 'BS_SHOP_NAME', '' ),
				(string) $this->config->get( 'BS_SHOP_ADDR1', '' ),
				(string) $this->config->get( 'BS_SHOP_ADDR2', '' ),
				trim( $this->config->get( 'BS_SHOP_CODE', '' ) . ' ' . $this->config->get( 'BS_SHOP_CITY', '' ) ),
				(string) $this->config->get( 'BS_SHOP_DETAILS', '' ),
			)
		);

		return array(
			'id_order'                => $order->id(),
			'total_discount_tax_excl' => $order->get( 'total_discounts_tax_excl' ),
			'total_discount_tax_incl' => $order->get( 'total_discounts_tax_incl' ),
			'total_paid_tax_excl'     => $order->get( 'total_paid_tax_excl' ),
			'total_paid_tax_incl'     => $order->get( 'total_paid_tax_incl' ),
			'total_products'          => $order->get( 'total_products' ),
			'total_products_wt'       => $order->get( 'total_products_wt' ),
			'total_shipping_tax_excl' => $order->get( 'total_shipping_tax_excl' ),
			'total_shipping_tax_incl' => $order->get( 'total_shipping_tax_incl' ),
			'total_wrapping_tax_excl' => $order->get( 'total_wrapping_tax_excl' ),
			'total_wrapping_tax_incl' => $order->get( 'total_wrapping_tax_incl' ),
			'shop_address'            => implode( "\n", $shop ),
			'invoice_address'         => implode( "\n", OrderPresenter::address_lines( Address::find( (int) $order->get( 'id_address_invoice' ) ) ) ),
			'delivery_address'        => implode( "\n", OrderPresenter::address_lines( Address::find( (int) $order->get( 'id_address_delivery' ) ) ) ),
		);
	}

	/**
	 * Tax rows of the shipping and gift wrapping of an invoice.
	 *
	 * @param Order        $order   Order.
	 * @param OrderInvoice $invoice Invoice.
	 */
	private function invoice_taxes( Order $order, OrderInvoice $invoice ): void {
		$address = Address::find( (int) $order->get( 'id_address_delivery' ) );
		$carrier = Carrier::find( (int) $order->get( 'id_carrier' ) );
		$groups  = array(
			'shipping' => array( null === $carrier ? 0 : (int) $carrier->get( 'id_tax_rules_group' ), (float) $order->get( 'total_shipping_tax_incl' ) - (float) $order->get( 'total_shipping_tax_excl' ) ),
			'wrapping' => array( (int) $this->config->get( 'BS_GIFT_WRAPPING_TAX_RULES_GROUP', '0' ), (float) $order->get( 'total_wrapping_tax_incl' ) - (float) $order->get( 'total_wrapping_tax_excl' ) ),
		);
		foreach ( $groups as $type => $group ) {
			if ( null === $address || $group[1] <= 0.0 ) {
				continue;
			}
			$taxes = $this->taxes->for_group( $group[0], (int) $address->get( 'id_country' ), (int) $address->get( 'id_state' ) );
			foreach ( OrderTaxes::split( $taxes, $group[1] ) as $id_tax => $amount ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				self::must( false !== $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_order_invoice, type, id_tax, amount) VALUES (%d, %s, %d, %f) ON DUPLICATE KEY UPDATE amount = VALUES(amount)', $this->db->prefix . 'bs_store_order_invoice_tax', $invoice->id(), $type, $id_tax, $amount ) ), 'invoice tax' );
			}
		}
	}

	/**
	 * Gives the order's latest invoice the next delivery slip number.
	 *
	 * @param Order $order Order; delivery_number is set on it.
	 */
	private function delivery_slip( Order $order ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; locks the numbers until the transaction ends.
		$max     = (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(MAX(delivery_number), 0) FROM %i FOR UPDATE', OrderInvoice::table() ) );
		$number  = OrderMath::next_number( $max, (int) $this->config->get( 'BS_DELIVERY_NUMBER', '0' ) );
		$invoice = OrderInvoice::paginate(
			array(
				'where'   => array( 'id_order' => $order->id() ),
				'orderby' => 'id_order_invoice',
				'order'   => 'DESC',
			)
		)['rows'][0] ?? null;
		if ( null === $invoice ) {
			return;
		}
		$invoice->set( 'delivery_number', $number );
		$invoice->set( 'delivery_date', current_time( 'mysql' ) );
		self::must( $invoice->save(), 'delivery slip' );
		$order->set( 'delivery_number', $number );
	}

	/**
	 * Flags of a status for OrderTransition.
	 *
	 * @param OrderState $state Status.
	 * @return array<string,mixed>
	 */
	private static function flags( OrderState $state ): array {
		$flags = array(
			'id'       => $state->id(),
			'template' => (string) $state->get( 'template' ),
		);
		foreach ( array( 'logable', 'invoice', 'delivery', 'paid', 'shipped', 'send_email' ) as $flag ) {
			$flags[ $flag ] = 1 === (int) $state->get( $flag );
		}

		return $flags;
	}

	/**
	 * A status that exists and is not deleted.
	 *
	 * @param int $id_order_state Status.
	 * @throws RuntimeException When there is none.
	 */
	public static function state_or_fail( int $id_order_state ): OrderState {
		$state = $id_order_state > 0 ? OrderState::find( $id_order_state ) : null;
		if ( null === $state || 1 === (int) $state->get( 'deleted' ) ) {
			throw new RuntimeException( esc_html__( 'This order status does not exist.', 'bs-store' ) );
		}

		return $state;
	}

	/**
	 * Stops the transaction when a write failed.
	 *
	 * @param bool   $done Whether it worked.
	 * @param string $what What was written.
	 * @throws RuntimeException When it did not.
	 */
	private static function must( bool $done, string $what ): void {
		if ( ! $done ) {
			throw new RuntimeException( esc_html( 'Writing the ' . $what . ' failed.' ) );
		}
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What went wrong.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed order change must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
