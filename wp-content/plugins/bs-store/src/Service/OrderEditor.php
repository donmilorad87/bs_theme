<?php
/**
 * Changes to a placed order from the back office: lines, vouchers, addresses and the tracking number.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderCarrier;
use BlazingSun\Store\Model\OrderCartRule;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\Product;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * As thirty bees' order page: every change rewrites the line's taxes, recomputes the order totals (and those of its
 * latest invoice) with OrderMath, and moves the stock when the order holds stock (stock_reserved). Shipping is kept as
 * it was charged. Each change runs in one transaction; the RuntimeException message is for the shop owner.
 */
final class OrderEditor {

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db     WordPress database object.
	 * @param Configuration     $config Store settings.
	 * @param StockService      $stock  Quantities.
	 * @param OrderStateService $states Order lines.
	 * @param OrderTaxes        $taxes  Taxes of a tax rules group at an address.
	 * @param OrderMailer       $mailer Emails.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly StockService $stock,
		private readonly OrderStateService $states,
		private readonly OrderTaxes $taxes,
		private readonly OrderMailer $mailer
	) {}

	/**
	 * Changes the quantity and unit price (without tax) of a line.
	 *
	 * @param Order $order           Order.
	 * @param int   $id_order_detail Line.
	 * @param int   $quantity        New quantity; not below what was refunded or returned.
	 * @param float $unit_excl       New unit price without tax.
	 * @throws RuntimeException When the change is not possible or could not be saved.
	 */
	public function update_line( Order $order, int $id_order_detail, int $quantity, float $unit_excl ): void {
		$detail = $this->line_of( $order, $id_order_detail );
		$locked = (int) $detail->get( 'product_quantity_refunded' ) + (int) $detail->get( 'product_quantity_return' );
		if ( $quantity < max( 1, $locked ) ) {
			throw new RuntimeException( esc_html__( 'The quantity must be at least 1 and not less than what was already refunded or returned.', 'bs-store' ) );
		}
		$delta = $quantity - (int) $detail->get( 'product_quantity' );
		$this->run(
			$order,
			function () use ( $order, $detail, $quantity, $unit_excl, $delta ): void {
				$this->write_line( $order, $detail, $quantity, $unit_excl, (float) $detail->get( 'tax_rate' ) );
				$this->take_stock( $order, $detail, $delta );
			}
		);
	}

	/**
	 * Adds a product to the order.
	 *
	 * @param Order      $order                Order.
	 * @param int        $id_product           Product.
	 * @param int        $id_product_attribute Combination; 0 = the product's default combination, if it has one.
	 * @param int        $quantity             Quantity.
	 * @param float|null $unit_excl            Unit price without tax; null = the product's price for the order's customer.
	 * @throws RuntimeException When the product cannot be added.
	 */
	public function add_line( Order $order, int $id_product, int $id_product_attribute, int $quantity, ?float $unit_excl ): void {
		$product = $id_product > 0 ? Product::find( $id_product ) : null;
		$chosen  = $id_product_attribute > 0 ? Combination::find( $id_product_attribute ) : null;
		if ( null === $product || $quantity < 1 || ( $id_product_attribute > 0 && ( null === $chosen || (int) $chosen->get( 'id_product' ) !== $id_product ) ) ) {
			throw new RuntimeException( esc_html__( 'Choose a product, one of its combinations and a quantity of 1 or more.', 'bs-store' ) );
		}
		$attribute = $id_product_attribute > 0 ? $id_product_attribute : $this->default_combination( $id_product );
		$unit_excl = $unit_excl ?? $this->customer_price( $order, $id_product, $attribute, $quantity );
		$this->run(
			$order,
			function () use ( $order, $product, $attribute, $quantity, $unit_excl ): void {
				$detail = new OrderDetail( $this->new_line_columns( $order, $product, $attribute ) );
				$this->write_line( $order, $detail, $quantity, $unit_excl, $this->rate( $order, (int) $product->get( 'id_tax_rules_group' ) ) );
				$this->take_stock( $order, $detail, $quantity );
			}
		);
	}

	/**
	 * Removes a line; the stock it held goes back. The last line and refunded lines stay.
	 *
	 * @param Order $order           Order.
	 * @param int   $id_order_detail Line.
	 * @throws RuntimeException When the line cannot be removed.
	 */
	public function remove_line( Order $order, int $id_order_detail ): void {
		$detail = $this->line_of( $order, $id_order_detail );
		if ( count( $this->states->details( $order ) ) < 2 || (int) $detail->get( 'product_quantity_refunded' ) > 0 || (int) $detail->get( 'product_quantity_return' ) > 0 ) {
			throw new RuntimeException( esc_html__( 'This line cannot be removed: it is the last product of the order (cancel the order instead) or it was refunded or returned.', 'bs-store' ) );
		}
		$this->run(
			$order,
			function () use ( $order, $detail ): void {
				$this->take_stock( $order, $detail, -1 * ( (int) $detail->get( 'product_quantity' ) - (int) $detail->get( 'product_quantity_reinjected' ) ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				self::must( false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE id_order_detail = %d', $this->db->prefix . 'bs_store_order_detail_tax', $detail->id() ) ), 'line taxes' );
				self::must( $detail->delete(), 'line' );
			}
		);
	}

	/**
	 * Adds a discount to the order.
	 *
	 * @param Order  $order Order.
	 * @param string $name  Name shown to the customer.
	 * @param string $type  percent | amount (with tax).
	 * @param float  $value Percent or amount.
	 * @throws RuntimeException When the discount is not valid.
	 */
	public function add_discount( Order $order, string $name, string $type, float $value ): void {
		$name = trim( sanitize_text_field( $name ) );
		try {
			$pair    = static fn( string $excl, string $incl ): array => array(
				'excl' => (float) $order->get( $excl ),
				'incl' => (float) $order->get( $incl ),
			);
			$amounts = OrderMath::discount_amounts( $type, $value, $pair( 'total_products', 'total_products_wt' ), $pair( 'total_paid_tax_excl', 'total_paid_tax_incl' ), $this->precision( $order ) );
		} catch ( \InvalidArgumentException $e ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'Give the discount a name and a percent between 0 and 100 or an amount over 0.', 'bs-store' ), 0, $e );
		}
		if ( '' === $name ) {
			throw new RuntimeException( esc_html__( 'Give the discount a name and a percent between 0 and 100 or an amount over 0.', 'bs-store' ) );
		}
		$this->run(
			$order,
			function () use ( $order, $name, $amounts ): void {
				$row = new OrderCartRule(
					array(
						'id_order'         => $order->id(),
						'id_order_invoice' => $this->latest_invoice_id( $order ),
						'name'             => mb_substr( $name, 0, 254 ),
						'value'            => $amounts['incl'],
						'value_tax_excl'   => $amounts['excl'],
					)
				);
				self::must( $row->save(), 'discount' );
			}
		);
	}

	/**
	 * Removes a discount from the order.
	 *
	 * @param Order $order              Order.
	 * @param int   $id_order_cart_rule Discount row.
	 * @throws RuntimeException When it is not a discount of this order.
	 */
	public function remove_discount( Order $order, int $id_order_cart_rule ): void {
		$row = OrderCartRule::find( $id_order_cart_rule );
		if ( null === $row || (int) $row->get( 'id_order' ) !== $order->id() ) {
			throw new RuntimeException( esc_html__( 'This discount is not on the order.', 'bs-store' ) );
		}
		$this->run( $order, static fn(): bool => self::must( $row->delete(), 'discount' ) );
	}

	/**
	 * Uses another address of the customer for delivery or invoice.
	 *
	 * @param Order  $order      Order.
	 * @param string $which      delivery | invoice.
	 * @param int    $id_address Address of the order's customer.
	 * @throws RuntimeException When the address is not one of the customer's.
	 */
	public function set_address( Order $order, string $which, int $id_address ): void {
		$address = $id_address > 0 ? Address::find( $id_address ) : null;
		if ( ! in_array( $which, array( 'delivery', 'invoice' ), true ) || null === $address || (int) $address->get( 'id_customer' ) !== (int) $order->get( 'id_customer' ) || 1 === (int) $address->get( 'deleted' ) ) {
			throw new RuntimeException( esc_html__( 'Choose one of the customer\'s addresses.', 'bs-store' ) );
		}
		$order->set( 'id_address_' . $which, $address->id() );
		if ( ! $order->save() ) {
			throw new RuntimeException( esc_html__( 'The order could not be saved. Please try again.', 'bs-store' ) );
		}
	}

	/**
	 * Saves the tracking number of the parcel and, when asked, emails it to the customer ("in transit").
	 *
	 * @param Order  $order  Order.
	 * @param string $number Tracking number: letters, digits and ~:#,%&_=()[].?+-@/ and spaces, up to 64.
	 * @param bool   $notify Email the customer.
	 * @throws RuntimeException For a number that is not valid or an order without a carrier.
	 */
	public function set_tracking( Order $order, string $number, bool $notify ): void {
		$number  = trim( $number );
		$carrier = OrderCarrier::paginate(
			array(
				'where'   => array( 'id_order' => $order->id() ),
				'orderby' => 'id_order_carrier',
				'order'   => 'DESC',
			)
		)['rows'][0] ?? null;
		if ( null === $carrier || mb_strlen( $number ) > 64 || 1 !== preg_match( '/^[~:#,%&_=()\[\].? +\-@\/a-zA-Z0-9]+$/', $number ) ) {
			throw new RuntimeException( esc_html__( 'The tracking number is not valid (letters, digits and simple signs, up to 64), or the order has no carrier.', 'bs-store' ) );
		}
		$carrier->set( 'tracking_number', $number );
		$order->set( 'shipping_number', $number );
		if ( ! $carrier->save() || ! $order->save() ) {
			throw new RuntimeException( esc_html__( 'The order could not be saved. Please try again.', 'bs-store' ) );
		}
		if ( $notify ) {
			$this->mailer->in_transit( $order );
		}
	}

	/**
	 * Runs a change in a transaction, recomputes the totals, then tells the storefront the stock may have changed.
	 *
	 * @param Order    $order Order (its totals are updated on it too).
	 * @param callable $work  The change.
	 * @throws RuntimeException When it failed (nothing is changed then).
	 */
	private function run( Order $order, callable $work ): void {
		try {
			Transaction::run(
				$this->db,
				function () use ( $order, $work ): void {
					$work();
					$this->recompute( $order );
				}
			);
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed order change must leave a trace.
			error_log( '[bs-store] Editing order ' . $order->id() . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'The order could not be changed. Please try again.', 'bs-store' ), 0, $e );
		}
		foreach ( $this->states->details( $order ) as $detail ) {
			if ( $this->stock->depends_on_stock( (int) $detail->get( 'product_id' ) ) ) {
				$this->stock->synchronize( (int) $detail->get( 'product_id' ) );
			}
		}
		do_action( 'bs_store_catalog_changed' );
	}

	/**
	 * Writes a line's quantity, prices and taxes.
	 *
	 * @param Order       $order     Order.
	 * @param OrderDetail $detail    Line (new or existing).
	 * @param int         $quantity  Quantity.
	 * @param float       $unit_excl Unit price without tax.
	 * @param float       $rate      Tax rate of the line.
	 */
	private function write_line( Order $order, OrderDetail $detail, int $quantity, float $unit_excl, float $rate ): void {
		$amounts = OrderMath::line_amounts( $unit_excl, $rate, $quantity, $this->precision( $order ) );
		foreach ( array(
			'product_quantity'     => $quantity,
			'unit_price_tax_excl'  => $amounts['unit_excl'],
			'unit_price_tax_incl'  => $amounts['unit_incl'],
			'total_price_tax_excl' => $amounts['total_excl'],
			'total_price_tax_incl' => $amounts['total_incl'],
			'tax_rate'             => $rate,
		) as $column => $value ) {
			$detail->set( $column, $value );
		}
		self::must( $detail->save(), 'line' );
		$p = $this->db->prefix . 'bs_store_';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		self::must( false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE id_order_detail = %d', $p . 'order_detail_tax', $detail->id() ) ), 'line taxes' );
		$taxes = $this->line_taxes( $order, (int) $detail->get( 'id_tax_rules_group' ) );
		$unit  = OrderTaxes::split( $taxes, $amounts['unit_incl'] - $amounts['unit_excl'] );
		$total = OrderTaxes::split( $taxes, $amounts['total_incl'] - $amounts['total_excl'] );
		foreach ( $unit as $id_tax => $amount ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			self::must( false !== $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_order_detail, id_tax, unit_amount, total_amount) VALUES (%d, %d, %f, %f)', $p . 'order_detail_tax', $detail->id(), $id_tax, $amount, $total[ $id_tax ] ) ), 'line tax' );
		}
	}

	/**
	 * Takes (positive delta) or gives back (negative) stock for a line, when the order holds stock.
	 *
	 * @param Order       $order  Order.
	 * @param OrderDetail $detail Line.
	 * @param int         $delta  Units more (or fewer) on the line.
	 */
	private function take_stock( Order $order, OrderDetail $detail, int $delta ): void {
		$product = (int) $detail->get( 'product_id' );
		if ( 0 === $delta || 1 !== (int) $order->get( 'stock_reserved' ) || $this->stock->depends_on_stock( $product ) ) {
			return;
		}
		self::must( $this->stock->update_quantity( $product, (int) $detail->get( 'product_attribute_id' ), -1 * $delta ), 'stock of product ' . $product );
	}

	/**
	 * Recomputes and saves the order totals and those of its latest invoice.
	 *
	 * @param Order $order Order.
	 */
	private function recompute( Order $order ): void {
		$lines  = array();
		$weight = 0.0;
		foreach ( $this->states->details( $order ) as $detail ) {
			$lines[] = array(
				'total_excl' => (float) $detail->get( 'total_price_tax_excl' ),
				'total_incl' => (float) $detail->get( 'total_price_tax_incl' ),
			);
			$weight += (float) $detail->get( 'product_weight' ) * (int) $detail->get( 'product_quantity' );
		}
		$this->recompute_weight( $order, $weight );
		$discounts = array();
		foreach ( $this->discounts( $order ) as $row ) {
			$discounts[] = array(
				'excl' => (float) $row->get( 'value_tax_excl' ),
				'incl' => (float) $row->get( 'value' ),
			);
		}
		$pair   = static fn( string $prefix ): array => array(
			'excl' => (float) $order->get( $prefix . '_tax_excl' ),
			'incl' => (float) $order->get( $prefix . '_tax_incl' ),
		);
		$totals = OrderMath::order_totals( $lines, $pair( 'total_shipping' ), $pair( 'total_wrapping' ), $discounts, $this->precision( $order ) );
		foreach ( array(
			'total_products'           => $totals['products_excl'],
			'total_products_wt'        => $totals['products_incl'],
			'total_discounts'          => $totals['discounts_incl'],
			'total_discounts_tax_incl' => $totals['discounts_incl'],
			'total_discounts_tax_excl' => $totals['discounts_excl'],
			'total_paid'               => $totals['paid_incl'],
			'total_paid_tax_incl'      => $totals['paid_incl'],
			'total_paid_tax_excl'      => $totals['paid_excl'],
		) as $column => $value ) {
			$order->set( $column, $value );
		}
		self::must( $order->save(), 'order' );
		$this->recompute_invoice( $order, $totals );
	}

	/**
	 * Gives the order's carrier row the new parcel weight (thirty bees' updateOrderCarrierWeight); shipping stays.
	 *
	 * @param Order $order  Order.
	 * @param float $weight Weight of the lines.
	 */
	private function recompute_weight( Order $order, float $weight ): void {
		$carrier = OrderCarrier::paginate(
			array(
				'where'   => array( 'id_order' => $order->id() ),
				'orderby' => 'id_order_carrier',
				'order'   => 'DESC',
			)
		)['rows'][0] ?? null;
		if ( null !== $carrier ) {
			$carrier->set( 'weight', round( $weight, 6 ) );
			self::must( $carrier->save(), 'carrier weight' );
		}
	}

	/**
	 * Copies the new totals to the order's latest invoice, if it has one.
	 *
	 * @param Order               $order  Order.
	 * @param array<string,float> $totals OrderMath::order_totals().
	 */
	private function recompute_invoice( Order $order, array $totals ): void {
		$invoice = $this->latest_invoice_id( $order ) > 0 ? OrderInvoice::find( $this->latest_invoice_id( $order ) ) : null;
		if ( null === $invoice ) {
			return;
		}
		$invoice->set( 'total_products', $totals['products_excl'] );
		$invoice->set( 'total_products_wt', $totals['products_incl'] );
		$invoice->set( 'total_discount_tax_excl', $totals['discounts_excl'] );
		$invoice->set( 'total_discount_tax_incl', $totals['discounts_incl'] );
		$invoice->set( 'total_paid_tax_excl', $totals['paid_excl'] );
		$invoice->set( 'total_paid_tax_incl', $totals['paid_incl'] );
		self::must( $invoice->save(), 'invoice' );
	}

	/**
	 * Columns of a new line, before its quantity and prices.
	 *
	 * @param Order   $order     Order.
	 * @param Product $product   Product.
	 * @param int     $attribute Combination, 0 for none.
	 * @return array<string,mixed>
	 */
	private function new_line_columns( Order $order, Product $product, int $attribute ): array {
		$combination = $attribute > 0 ? Combination::find( $attribute ) : null;
		$pick        = static fn( string $column ): string => null !== $combination && '' !== (string) $combination->get( $column ) ? (string) $combination->get( $column ) : (string) $product->get( $column );
		$label       = $this->combination_label( $product->id(), $attribute );
		$taxes       = $this->line_taxes( $order, (int) $product->get( 'id_tax_rules_group' ) );
		$wholesale   = null !== $combination && (float) $combination->get( 'wholesale_price' ) > 0 ? (float) $combination->get( 'wholesale_price' ) : (float) $product->get( 'wholesale_price' );

		return array(
			'id_order'                 => $order->id(),
			'id_order_invoice'         => $this->latest_invoice_id( $order ),
			'id_shop'                  => (int) $order->get( 'id_shop' ),
			'product_id'               => $product->id(),
			'product_attribute_id'     => $attribute,
			'product_name'             => mb_substr( (string) $product->get( 'name' ) . ( '' !== $label ? ' - ' . $label : '' ), 0, 255 ),
			'product_reference'        => $pick( 'reference' ),
			'product_ean13'            => $pick( 'ean13' ),
			'product_upc'              => $pick( 'upc' ),
			'product_weight'           => (float) $product->get( 'weight' ) + ( null === $combination ? 0.0 : (float) $combination->get( 'weight' ) ),
			'id_tax_rules_group'       => (int) $product->get( 'id_tax_rules_group' ),
			'tax_name'                 => mb_substr( implode( ' + ', array_column( $taxes, 'name' ) ), 0, 32 ),
			'product_price'            => round( (float) $product->get( 'price' ) + ( null === $combination ? 0.0 : (float) $combination->get( 'price' ) ), 6 ),
			'original_product_price'   => round( (float) $product->get( 'price' ) + ( null === $combination ? 0.0 : (float) $combination->get( 'price' ) ), 6 ),
			'purchase_supplier_price'  => $wholesale,
			'original_wholesale_price' => $wholesale,
		);
	}

	/**
	 * "Size: M, Colour: Red" for a combination, '' for none.
	 *
	 * @param int $id_product Product.
	 * @param int $attribute  Combination.
	 */
	private function combination_label( int $id_product, int $attribute ): string {
		if ( $attribute <= 0 ) {
			return '';
		}
		$repository = new ProductRepository( $this->db );
		$values     = array_column( $repository->attribute_values( $id_product ), null, 'id_attribute' );
		$parts      = array();
		foreach ( $repository->combinations( $id_product ) as $combination ) {
			if ( (int) $combination['id_product_attribute'] !== $attribute ) {
				continue;
			}
			foreach ( $combination['attributes'] as $id_attribute ) {
				if ( isset( $values[ $id_attribute ] ) ) {
					$parts[] = $values[ $id_attribute ]['group_name'] . ': ' . $values[ $id_attribute ]['name'];
				}
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Default combination of a product, 0 when it has none.
	 *
	 * @param int $id_product Product.
	 */
	private function default_combination( int $id_product ): int {
		$rows = Combination::paginate(
			array(
				'where'    => array( 'id_product' => $id_product ),
				'per_page' => 500,
			)
		)['rows'];
		foreach ( $rows as $row ) {
			if ( 1 === (int) $row->get( 'default_on' ) ) {
				return $row->id();
			}
		}

		return isset( $rows[0] ) ? $rows[0]->id() : 0;
	}

	/**
	 * Unit price without tax the order's customer would pay now (worked out as that customer, as OrderServices does).
	 *
	 * @param Order $order     Order.
	 * @param int   $product   Product.
	 * @param int   $attribute Combination.
	 * @param int   $quantity  Quantity, for quantity discounts.
	 */
	private function customer_price( Order $order, int $product, int $attribute, int $quantity ): float {
		$customer = Customer::find( (int) $order->get( 'id_customer' ) );
		$user     = null === $customer ? 0 : (int) $customer->get( 'id_user' );
		$prices   = new PriceService( $this->db, $this->config, (int) $order->get( 'id_shop' ) );
		$previous = get_current_user_id();
		wp_set_current_user( $user );
		$context = $prices->default_context();
		wp_set_current_user( $previous );

		return $prices->price( $product, $attribute, $quantity, $context )->price_excl;
	}

	/**
	 * Tax rate of a tax rules group at the order's delivery address.
	 *
	 * @param Order $order              Order.
	 * @param int   $id_tax_rules_group Group.
	 */
	private function rate( Order $order, int $id_tax_rules_group ): float {
		return (float) array_sum( array_column( $this->line_taxes( $order, $id_tax_rules_group ), 'rate' ) );
	}

	/**
	 * Taxes of a tax rules group at the order's delivery address.
	 *
	 * @param Order $order              Order.
	 * @param int   $id_tax_rules_group Group.
	 * @return array<int,array{id_tax:int,name:string,rate:float}>
	 */
	private function line_taxes( Order $order, int $id_tax_rules_group ): array {
		$address = Address::find( (int) $order->get( 'id_address_delivery' ) );

		return null === $address ? array() : $this->taxes->for_group( $id_tax_rules_group, (int) $address->get( 'id_country' ), (int) $address->get( 'id_state' ) );
	}

	/**
	 * Discount rows of the order.
	 *
	 * @param Order $order Order.
	 * @return OrderCartRule[]
	 */
	public function discounts( Order $order ): array {
		return OrderCartRule::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => 200,
			)
		)['rows'];
	}

	/**
	 * A line of this order.
	 *
	 * @param Order $order           Order.
	 * @param int   $id_order_detail Line.
	 * @throws RuntimeException When it is not a line of the order.
	 */
	private function line_of( Order $order, int $id_order_detail ): OrderDetail {
		$detail = $id_order_detail > 0 ? OrderDetail::find( $id_order_detail ) : null;
		if ( null === $detail || (int) $detail->get( 'id_order' ) !== $order->id() ) {
			throw new RuntimeException( esc_html__( 'This product is not on the order.', 'bs-store' ) );
		}

		return $detail;
	}

	/**
	 * Latest invoice of the order, 0 for none.
	 *
	 * @param Order $order Order.
	 */
	private function latest_invoice_id( Order $order ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(MAX(id_order_invoice), 0) FROM %i WHERE id_order = %d', OrderInvoice::table(), $order->id() ) );
	}

	/**
	 * Decimals of the order's currency.
	 *
	 * @param Order $order Order.
	 */
	private function precision( Order $order ): int {
		return OrderPresenter::precision( (int) $order->get( 'id_currency' ) );
	}

	/**
	 * Stops the transaction when a write failed.
	 *
	 * @param bool   $done Whether it worked.
	 * @param string $what What was written.
	 * @throws RuntimeException When it did not.
	 */
	private static function must( bool $done, string $what ): bool {
		if ( ! $done ) {
			throw new RuntimeException( esc_html( 'Writing the ' . $what . ' failed.' ) );
		}

		return true;
	}
}
