<?php
/**
 * Turns a cart into an order (thirty bees' validateOrder).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Cart;
use BlazingSun\Store\Model\Combination;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Group;
use BlazingSun\Store\Model\Message;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderCarrier;
use BlazingSun\Store\Model\OrderCartRule;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Model\ProductDownload;
use Closure;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * create_from_cart() checks the cart again, copies every line with its prices and taxes into order_detail, stores the
 * totals, carrier and vouchers, records the payment, gives the order its first status (stock is taken there) — all in
 * one transaction — then sends the emails and fires bs_store_order_created. A cart becomes one order (unique id_cart):
 * once it is an order, CartService starts a new cart for the customer.
 */
final class OrderService {

	/**
	 * Constructor.
	 *
	 * @param wpdb                    $db         WordPress database object.
	 * @param Configuration           $config     Store settings.
	 * @param Closure                 $carts      fn( Cart ): CartService — the cart service of a given cart, priced for its customer.
	 * @param StockService            $stock      Quantities.
	 * @param OrderStateService       $states     Status changes.
	 * @param OrderPaymentService     $payments   Payments.
	 * @param CartRuleSourceInterface $cart_rules Vouchers.
	 * @param OrderMailer             $mailer     Emails.
	 * @param OrderTaxes              $taxes      Tax names of the lines.
	 * @param OrderMessageService     $messages   Order messages (the customer's checkout message).
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly Closure $carts,
		private readonly StockService $stock,
		private readonly OrderStateService $states,
		private readonly OrderPaymentService $payments,
		private readonly CartRuleSourceInterface $cart_rules,
		private readonly OrderMailer $mailer,
		private readonly OrderTaxes $taxes,
		private readonly OrderMessageService $messages
	) {}

	/**
	 * Places the order of a cart.
	 *
	 * @param Cart                $cart           Cart of a logged-in customer, with addresses (and a carrier when shipped).
	 * @param string              $payment_method Payment method name, stored on the order.
	 * @param int                 $id_order_state First status.
	 * @param float               $amount_paid    Amount paid or to be paid; must be the order total or the order gets the payment error status.
	 * @param array<string,mixed> $extra          module (method id), transaction_id, fee_tax_incl (payment charge), message (customer's note),
	 *                                            force (true when a gateway already took the money: stock problems give an out-of-stock status instead of a refusal).
	 * @throws RuntimeException With a message for the customer when the order cannot be placed.
	 */
	public function create_from_cart( Cart $cart, string $payment_method, int $id_order_state, float $amount_paid, array $extra = array() ): Order {
		$priced = $this->priced( $cart );
		$state  = $this->checked_state( $cart, $priced, OrderStateService::state_or_fail( $id_order_state ), ! empty( $extra['force'] ) );
		$fee    = OrderMath::split_tax( max( 0.0, (float) ( $extra['fee_tax_incl'] ?? 0 ) ), $priced['carrier_tax_rate'], $priced['precision'] );
		$total  = round( (float) $priced['paid_incl'] + $fee['incl'], $priced['precision'] );
		if ( 1 === (int) $state->get( 'logable' ) && ! OrderMath::payment_matches( $amount_paid, $total, $priced['precision'] ) ) {
			self::log( 'Cart ' . $cart->id() . ': ' . $amount_paid . ' paid for a total of ' . $total . '; the order gets the payment error status.' );
			$state = OrderStateService::state_or_fail( (int) $this->config->get( 'BS_OS_ERROR', '7' ) );
		}
		try {
			$applied = Transaction::run(
				$this->db,
				function () use ( $cart, $priced, $fee, $payment_method, $extra, $state, $amount_paid ): array {
					$order = $this->insert_order( $cart, $priced, $fee, $payment_method, $extra );
					$this->insert_lines( $order, $priced['lines'], $priced['attributes'] );
					$this->insert_carrier( $order, $priced );
					$this->insert_vouchers( $order, $priced['discounts'] );
					if ( 1 === (int) $state->get( 'logable' ) && $amount_paid > 0 ) {
						self::must( null !== $this->payments->add( $order, $amount_paid, $payment_method, (string) ( $extra['transaction_id'] ?? '' ) ), 'payment' );
					}

					return $this->states->apply( $order, $state, 0 );
				}
			);
		} catch ( Throwable $e ) {
			self::log( 'Placing the order of cart ' . $cart->id() . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'Your order could not be saved. Please try again or contact us.', 'bs-store' ), 0, $e );
		}
		$this->finish( $applied, $priced['discounts'], (string) ( $extra['message'] ?? '' ) );

		return $applied['order'];
	}

	/**
	 * Totals of a cart as an order would get them: CartService::totals() with the vouchers, plus discounts,
	 * carrier_tax_rate, id_currency, currency (ISO), precision and conversion_rate.
	 *
	 * @param Cart $cart Cart.
	 * @return array<string,mixed>
	 */
	public function totals_for( Cart $cart ): array {
		$priced = $this->priced( $cart );
		unset( $priced['service'], $priced['lines'], $priced['attributes'] );

		return $priced;
	}

	/**
	 * The order placed from a cart, null when the cart is not an order.
	 *
	 * @param int $id_cart Cart.
	 */
	public function find_by_cart( int $id_cart ): ?Order {
		return Order::paginate( array( 'where' => array( 'id_cart' => $id_cart ) ) )['rows'][0] ?? null;
	}

	/**
	 * An order by id when the key matches its secure_key (the confirmation page link), else null.
	 *
	 * @param int    $id_order Order.
	 * @param string $key      Key from the link.
	 */
	public function find_by_key( int $id_order, string $key ): ?Order {
		$order = $id_order > 0 ? Order::find( $id_order ) : null;

		return null !== $order && CartRules::key_matches( (string) $order->get( 'secure_key' ), $key ) ? $order : null;
	}

	/**
	 * Cart service, vouchers, lines and totals of a cart.
	 *
	 * @param Cart $cart Cart.
	 * @return array<string,mixed>
	 */
	private function priced( Cart $cart ): array {
		$service   = ( $this->carts )( $cart );
		$discounts = $this->cart_rules->discounts_for_cart( $cart->id() );
		$totals    = $service->totals( $discounts );
		$rate      = 0.0;
		foreach ( $service->available_carriers( $discounts ) as $carrier ) {
			$rate = $carrier['id_carrier'] === $totals['id_carrier'] ? (float) $carrier['tax_rate'] : $rate;
		}
		$currency = Currency::find( (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' ) );

		return $totals + array(
			'service'          => $service,
			'lines'            => $service->order_lines(),
			'attributes'       => array_column( $service->lines(), 'attributes', 'key' ),
			'discounts'        => $discounts,
			'carrier_tax_rate' => $rate,
			'id_currency'      => null === $currency ? 0 : $currency->id(),
			'currency'         => null === $currency ? '' : strtoupper( (string) $currency->get( 'iso_code' ) ),
			'precision'        => null === $currency || 1 !== (int) $currency->get( 'decimals' ) ? 0 : (int) $currency->get( 'decimal_places' ),
			'conversion_rate'  => null === $currency ? 1.0 : (float) $currency->get( 'conversion_rate' ),
		);
	}

	/**
	 * Checks the cart again; returns the status to use (an out-of-stock one for a forced order with stock problems).
	 *
	 * @param Cart                $cart   Cart.
	 * @param array<string,mixed> $priced What priced() returned.
	 * @param OrderState          $state  Status asked for.
	 * @param bool                $force  The money is already taken: only refuse what cannot be an order at all.
	 * @throws RuntimeException With a message for the customer.
	 */
	private function checked_state( Cart $cart, array $priced, OrderState $state, bool $force ): OrderState {
		$customer = Customer::find( (int) $cart->get( 'id_customer' ) );
		$current  = $priced['service']->current();
		$refusal  = match ( true ) {
			null !== $this->find_by_cart( $cart->id() ) => __( 'This cart has already been ordered.', 'bs-store' ),
			null === $customer || 1 === (int) $customer->get( 'deleted' ) => __( 'Please log in to place your order.', 'bs-store' ),
			null === $current || $current->id() !== $cart->id() => __( 'Your cart cannot be found. Please reload the page.', 'bs-store' ),
			array() === $priced['lines'] => __( 'Your cart is empty.', 'bs-store' ),
			! $this->addresses_ok( $cart, $customer->id() ) => __( 'Please choose your delivery and invoice addresses.', 'bs-store' ),
			! $force && ! $priced['is_virtual'] && ( 0 === $priced['id_carrier'] || $priced['id_carrier'] !== (int) $cart->get( 'id_carrier' ) ) => __( 'Please choose a carrier.', 'bs-store' ),
			default => '',
		};
		if ( '' !== $refusal ) {
			throw new RuntimeException( esc_html( $refusal ) );
		}
		$errors = $priced['service']->check_quantities();
		if ( array() === $errors ) {
			return $state;
		}
		if ( ! $force ) {
			throw new RuntimeException( esc_html( (string) $errors[0] ) );
		}
		self::log( 'Cart ' . $cart->id() . ' was paid but ' . implode( ' ', $errors ) );

		return OrderStateService::state_or_fail( (int) $this->config->get( 1 === (int) $state->get( 'paid' ) ? 'BS_OS_OUTOFSTOCK_PAID' : 'BS_OS_OUTOFSTOCK_UNPAID', 1 === (int) $state->get( 'paid' ) ? '8' : '12' ) );
	}

	/**
	 * Whether both addresses of the cart belong to the customer and are not deleted.
	 *
	 * @param Cart $cart        Cart.
	 * @param int  $id_customer Customer.
	 */
	private function addresses_ok( Cart $cart, int $id_customer ): bool {
		foreach ( array( 'id_address_delivery', 'id_address_invoice' ) as $column ) {
			$address = Address::find( (int) $cart->get( $column ) );
			if ( null === $address || $id_customer !== (int) $address->get( 'id_customer' ) || 1 === (int) $address->get( 'deleted' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Writes the order row.
	 *
	 * @param Cart                 $cart           Cart.
	 * @param array<string,mixed>  $priced         Totals.
	 * @param array{excl:float,incl:float} $fee    Payment charge.
	 * @param string               $payment_method Method name.
	 * @param array<string,mixed>  $extra          Extras.
	 */
	private function insert_order( Cart $cart, array $priced, array $fee, string $payment_method, array $extra ): Order {
		$order = new Order(
			array(
				'reference'                => $this->unique_reference(),
				'id_shop_group'            => (int) $cart->get( 'id_shop_group' ),
				'id_shop'                  => (int) $cart->get( 'id_shop' ),
				'id_carrier'               => $priced['is_virtual'] ? 0 : (int) $priced['id_carrier'],
				'id_customer'              => (int) $cart->get( 'id_customer' ),
				'id_cart'                  => $cart->id(),
				'id_currency'              => $priced['id_currency'],
				'id_address_delivery'      => (int) $cart->get( 'id_address_delivery' ),
				'id_address_invoice'       => (int) $cart->get( 'id_address_invoice' ),
				'secure_key'               => wp_generate_password( 32, false, false ),
				'payment'                  => mb_substr( $payment_method, 0, 255 ),
				'module'                   => sanitize_key( (string) ( $extra['module'] ?? $payment_method ) ),
				'conversion_rate'          => $priced['conversion_rate'],
				'recyclable'               => (int) $cart->get( 'recyclable' ),
				'gift'                     => (int) $cart->get( 'gift' ),
				'gift_message'             => (string) $cart->get( 'gift_message' ),
				'total_discounts'          => $priced['discounts_incl'],
				'total_discounts_tax_incl' => $priced['discounts_incl'],
				'total_discounts_tax_excl' => $priced['discounts_excl'],
				'total_paid'               => $priced['paid_incl'] + $fee['incl'],
				'total_paid_tax_incl'      => $priced['paid_incl'] + $fee['incl'],
				'total_paid_tax_excl'      => $priced['paid_excl'] + $fee['excl'],
				'total_products'           => $priced['products_excl'],
				'total_products_wt'        => $priced['products_incl'],
				'total_shipping'           => $priced['shipping_incl'] + $fee['incl'],
				'total_shipping_tax_incl'  => $priced['shipping_incl'] + $fee['incl'],
				'total_shipping_tax_excl'  => $priced['shipping_excl'] + $fee['excl'],
				'carrier_tax_rate'         => $priced['carrier_tax_rate'],
				'total_wrapping'           => $priced['wrapping_incl'],
				'total_wrapping_tax_incl'  => $priced['wrapping_incl'],
				'total_wrapping_tax_excl'  => $priced['wrapping_excl'],
				'round_mode'               => (int) $this->config->get( 'BS_PRICE_ROUND_MODE', (string) Money::ROUND_HALF_UP ),
				'round_type'               => (int) $this->config->get( 'BS_ROUND_TYPE', (string) CartCalculator::ROUND_LINE ),
				'payment_fee'              => $fee['incl'],
			)
		);
		self::must( $order->save(), 'order (' . implode( ', ', array_keys( $order->validate() ) ) . ')' );

		return $order;
	}

	/**
	 * Copies the cart lines.
	 *
	 * @param Order                          $order  Order.
	 * @param array<int,array<string,mixed>> $lines  CartService::order_lines().
	 * @param array<string,string>           $labels Combination labels ("Size: M") by line key.
	 */
	private function insert_lines( Order $order, array $lines, array $labels ): void {
		$address  = Address::find( (int) $order->get( 'id_address_delivery' ) );
		$customer = Customer::find( (int) $order->get( 'id_customer' ) );
		$group    = null === $customer ? null : Group::find( (int) $customer->get( 'id_default_group' ) );
		foreach ( $lines as $line ) {
			$taxes  = null === $address ? array() : $this->taxes->for_group( (int) $line['product']->get( 'id_tax_rules_group' ), (int) $address->get( 'id_country' ), (int) $address->get( 'id_state' ) );
			$label  = (string) ( $labels[ CartRules::line_key( $line['product']->id(), (int) $line['id_product_attribute'] ) ] ?? '' );
			$detail = new OrderDetail( $this->detail_columns( $order, $line, $label, $taxes ) + array( 'group_reduction' => null === $group ? 0.0 : (float) $group->get( 'reduction' ) ) );
			self::must( $detail->save(), 'order line' );
			$unit_tax  = OrderTaxes::split( $taxes, $line['price']->price_incl - $line['price']->price_excl );
			$total_tax = OrderTaxes::split( $taxes, $line['total']['incl'] - $line['total']['excl'] );
			foreach ( $unit_tax as $id_tax => $amount ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				self::must( false !== $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_order_detail, id_tax, unit_amount, total_amount) VALUES (%d, %d, %f, %f)', $this->db->prefix . 'bs_store_order_detail_tax', $detail->id(), $id_tax, $amount, $total_tax[ $id_tax ] ) ), 'line tax' );
			}
		}
	}

	/**
	 * Columns of an order line, copied from the priced cart line.
	 *
	 * @param Order                                               $order Order.
	 * @param array<string,mixed>                                 $line  Priced line with its total.
	 * @param string                                              $label Combination label, '' for none.
	 * @param array<int,array{id_tax:int,name:string,rate:float}> $taxes Taxes of the line.
	 * @return array<string,mixed>
	 */
	private function detail_columns( Order $order, array $line, string $label, array $taxes ): array {
		$product     = $line['product'];
		$price       = $line['price'];
		$attribute   = (int) $line['id_product_attribute'];
		$combination = $attribute > 0 ? Combination::find( $attribute ) : null;
		$pick        = static fn( string $column ): string => null !== $combination && '' !== (string) $combination->get( $column ) ? (string) $combination->get( $column ) : (string) $product->get( $column );
		$specific    = is_array( $price->specific_price ) ? $price->specific_price : array();
		$type        = (string) ( $specific['reduction_type'] ?? '' );
		$by_quantity = (int) ( $specific['from_quantity'] ?? 1 ) > 1;
		$wholesale   = null !== $combination && (float) $combination->get( 'wholesale_price' ) > 0 ? (float) $combination->get( 'wholesale_price' ) : (float) $product->get( 'wholesale_price' );

		return array(
			'id_order'                   => $order->id(),
			'id_shop'                    => (int) $order->get( 'id_shop' ),
			'id_warehouse'               => $this->warehouse_for( $product->id(), $attribute, 1 === (int) $product->get( 'advanced_stock_management' ) ),
			'product_id'                 => $product->id(),
			'product_attribute_id'       => $attribute,
			'product_name'               => mb_substr( (string) $product->get( 'name' ) . ( '' !== $label ? ' - ' . $label : '' ), 0, 255 ),
			'product_quantity'           => (int) $line['quantity'],
			'product_quantity_in_stock'  => min( (int) $line['quantity'], max( 0, $this->stock->quantity( $product->id(), $attribute ) ) ),
			'product_price'              => $price->without_reduction_excl,
			'reduction_percent'          => 'percentage' === $type ? round( (float) ( $specific['reduction'] ?? 0 ) * 100, 2 ) : 0.0,
			'reduction_amount'           => 'amount' === $type ? $price->reduction_incl : 0.0,
			'reduction_amount_tax_incl'  => 'amount' === $type ? $price->reduction_incl : 0.0,
			'reduction_amount_tax_excl'  => 'amount' === $type ? $price->reduction_excl : 0.0,
			'product_quantity_discount'  => $by_quantity ? $price->reduction_incl : 0.0,
			'discount_quantity_applied'  => $by_quantity ? 1 : 0,
			'product_ean13'              => $pick( 'ean13' ),
			'product_upc'                => $pick( 'upc' ),
			'product_reference'          => $pick( 'reference' ),
			'product_supplier_reference' => $pick( 'supplier_reference' ),
			'product_weight'             => (float) $line['weight'],
			'id_tax_rules_group'         => (int) $product->get( 'id_tax_rules_group' ),
			'tax_name'                   => mb_substr( implode( ' + ', array_column( $taxes, 'name' ) ), 0, 32 ),
			'tax_rate'                   => $price->tax_rate,
			'ecotax'                     => $price->ecotax_excl,
			'ecotax_tax_rate'            => $price->ecotax_excl > 0 ? round( ( $price->ecotax_incl / $price->ecotax_excl - 1 ) * 100, 3 ) : 0.0,
			'total_price_tax_incl'       => $line['total']['incl'],
			'total_price_tax_excl'       => $line['total']['excl'],
			'unit_price_tax_incl'        => $price->price_incl,
			'unit_price_tax_excl'        => $price->price_excl,
			'purchase_supplier_price'    => $wholesale,
			'original_wholesale_price'   => $wholesale,
			'original_product_price'     => round( (float) $product->get( 'price' ) + ( null === $combination ? 0.0 : (float) $combination->get( 'price' ) ), 6 ),
		) + $this->download( $product->id(), ! empty( $line['is_virtual'] ) );
	}

	/**
	 * Download columns of a line: a private link key and its deadline, for a virtual product with an active file.
	 *
	 * @param int  $id_product Product.
	 * @param bool $is_virtual Whether the product is virtual.
	 * @return array<string,mixed>
	 */
	private function download( int $id_product, bool $is_virtual ): array {
		$file = $is_virtual ? ( ProductDownload::paginate(
			array(
				'where' => array(
					'id_product' => $id_product,
					'active'     => 1,
				),
			)
		)['rows'][0] ?? null ) : null;
		if ( null === $file ) {
			return array();
		}

		return array(
			'download_hash'     => bin2hex( random_bytes( 20 ) ),
			'download_nb'       => 0,
			'download_deadline' => OrderMath::download_deadline( (string) $file->get( 'date_expiration' ), (int) $file->get( 'nb_days_accessible' ), current_time( 'mysql' ) ),
		);
	}

	/**
	 * Warehouse a line will ship from: for a product on advanced stock, the first warehouse that stores it; else 0.
	 *
	 * @param int  $id_product           Product.
	 * @param int  $id_product_attribute Combination.
	 * @param bool $advanced             Whether the product uses advanced stock management.
	 */
	private function warehouse_for( int $id_product, int $id_product_attribute, bool $advanced ): int {
		if ( ! $advanced || ! $this->stock->depends_on_stock( $id_product ) ) {
			return 0;
		}
		// shortcut: the first warehouse storing the product; thirty bees picks by carrier — add that when shops run several warehouses.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT id_warehouse FROM %i WHERE id_product = %d AND id_product_attribute = %d ORDER BY id_warehouse LIMIT 1', $this->db->prefix . 'bs_store_warehouse_product_location', $id_product, $id_product_attribute ) );
	}

	/**
	 * Carrier row of the order.
	 *
	 * @param Order               $order  Order.
	 * @param array<string,mixed> $priced Totals.
	 */
	private function insert_carrier( Order $order, array $priced ): void {
		if ( 0 === (int) $order->get( 'id_carrier' ) ) {
			return;
		}
		$carrier = new OrderCarrier(
			array(
				'id_order'               => $order->id(),
				'id_carrier'             => (int) $order->get( 'id_carrier' ),
				'weight'                 => (float) $priced['weight'],
				'shipping_cost_tax_excl' => (float) $order->get( 'total_shipping_tax_excl' ),
				'shipping_cost_tax_incl' => (float) $order->get( 'total_shipping_tax_incl' ),
			)
		);
		self::must( $carrier->save(), 'order carrier' );
	}

	/**
	 * Vouchers of the order.
	 *
	 * @param Order                          $order     Order.
	 * @param array<int,array<string,mixed>> $discounts Vouchers of the cart.
	 */
	private function insert_vouchers( Order $order, array $discounts ): void {
		foreach ( $discounts as $discount ) {
			$row = new OrderCartRule(
				array(
					'id_order'       => $order->id(),
					'id_cart_rule'   => (int) ( $discount['id_cart_rule'] ?? 0 ),
					'name'           => '' !== (string) ( $discount['name'] ?? '' ) ? (string) $discount['name'] : (string) ( $discount['code'] ?? '-' ),
					'value'          => (float) ( $discount['value_tax_incl'] ?? 0 ),
					'value_tax_excl' => (float) ( $discount['value_tax_excl'] ?? 0 ),
					'free_shipping'  => empty( $discount['free_shipping'] ) ? 0 : 1,
				)
			);
			self::must( $row->save(), 'order voucher' );
		}
	}

	/**
	 * After the commit: vouchers counted as used, status follow-up, the customer's note, emails, the action.
	 *
	 * @param array<string,mixed>            $applied   OrderStateService::apply() result.
	 * @param array<int,array<string,mixed>> $discounts Vouchers.
	 * @param string                         $note      Customer's checkout message.
	 */
	private function finish( array $applied, array $discounts, string $note ): void {
		$order = $applied['order'];
		foreach ( $discounts as $discount ) {
			try {
				$remainder = $this->cart_rules->mark_used( (int) ( $discount['id_cart_rule'] ?? 0 ), (int) $order->get( 'id_customer' ), $order->id(), (float) ( $discount['value_tax_incl'] ?? 0 ) );
				if ( null !== $remainder ) {
					$this->mailer->voucher( $order, $remainder );
				}
			} catch ( Throwable $e ) {
				self::log( 'Order ' . $order->id() . ': counting voucher ' . (int) ( $discount['id_cart_rule'] ?? 0 ) . ' as used failed: ' . $e->getMessage() );
			}
		}
		$this->states->after( $applied );
		$note = trim( sanitize_textarea_field( $note ) );
		if ( '' !== $note ) {
			( new Message(
				array(
					'id_cart'     => (int) $order->get( 'id_cart' ),
					'id_customer' => (int) $order->get( 'id_customer' ),
					'id_order'    => $order->id(),
					'message'     => mb_substr( $note, 0, 255 ),
					'private'     => 0,
				)
			) )->save();
			$this->messages->add( $order, $note, 0 );
		}
		$this->mailer->confirmation( $order );
		$this->mailer->shop_notice( $order );
		do_action( 'bs_store_order_created', $order );
	}

	/**
	 * A reference no order uses yet.
	 */
	private function unique_reference(): string {
		for ( $try = 0; $try < 10; $try++ ) {
			$reference = OrderMath::reference();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
			if ( 0 === (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE reference = %s', Order::table(), $reference ) ) ) {
				return $reference;
			}
		}
		throw new RuntimeException( 'No free order reference.' );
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
	 * @param string $message What happened.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- order problems must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
