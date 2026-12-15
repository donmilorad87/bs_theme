<?php
/**
 * Sellers' parts of store orders: recorded when an order is placed, then following its statuses, credit slips and the
 * seller's shipping. The store order itself (invoice, payments, refunds) stays one order of the shop.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

use BlazingSun\Store\Model\Address;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;
use BlazingSun\Store\Model\OrderSlip;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\Transaction;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerCategory;
use BlazingSun\StoreMarketplace\Model\SellerOrder;
use BlazingSun\StoreMarketplace\Model\SellerOrderLine;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Money arithmetic is in Commission; this class reads and writes rows.
 */
final class SellerOrders {

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings.
	 * @param SellerMailer  $mailer Emails.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly SellerMailer $mailer
	) {}

	/**
	 * Records the sellers' parts of a new order (once; safe to call again) and emails each seller their lines.
	 *
	 * @param Order $order Order just placed.
	 */
	public function record( Order $order ): void {
		if ( array() !== SellerOrder::for_order( $order->id() ) ) {
			return;
		}
		$details = OrderDetail::paginate(
			array(
				'where'    => array( 'id_order' => $order->id() ),
				'per_page' => 1000,
			)
		)['rows'];
		$lines   = $this->lines( $details );
		if ( array() === array_filter( array_column( $lines, 'id_seller' ) ) ) {
			return;
		}
		$currency = (int) $order->get( 'id_currency' );
		$parts    = Commission::split(
			$lines,
			array(
				'discount_excl' => (float) $order->get( 'total_discounts_tax_excl' ),
				'discount_incl' => (float) $order->get( 'total_discounts_tax_incl' ),
				'shipping_incl' => (float) $order->get( 'total_shipping_tax_incl' ),
			),
			OrderPresenter::precision( $currency )
		);
		try {
			Transaction::run( $this->db, fn() => $this->write( $order->id(), $currency, $parts ) );
		} catch ( Throwable $e ) {
			Log::write( 'Recording the sellers of order ' . $order->id() . ' failed: ' . $e->getMessage() );
			return;
		}
		foreach ( array_keys( $parts ) as $id_seller ) {
			$this->mail_new_order( $order, $id_seller, $details );
		}
	}

	/**
	 * Order lines with their seller (0 = the shop's own) and commission rate.
	 *
	 * @param OrderDetail[] $details Order lines.
	 * @return array<int,array{id_order_detail:int,id_seller:int,excl:float,incl:float,rate:float}>
	 */
	private function lines( array $details ): array {
		$sellers    = array();
		$categories = SellerCategory::all();
		$fallback   = (string) $this->config->get( 'BS_MP_COMMISSION', '10' );
		$lines      = array();
		foreach ( $details as $detail ) {
			$owned     = SellerProduct::for_product( (int) $detail->get( 'product_id' ) );
			$id_seller = null === $owned ? 0 : (int) $owned->get( 'id_seller' );
			if ( $id_seller > 0 && ! array_key_exists( $id_seller, $sellers ) ) {
				$sellers[ $id_seller ] = Seller::find( $id_seller );
			}
			$product  = $id_seller > 0 ? Product::find( (int) $detail->get( 'product_id' ) ) : null;
			$category = null === $product ? '' : (string) ( $categories[ (int) $product->get( 'id_category_default' ) ]['commission'] ?? '' );
			$override = null === ( $sellers[ $id_seller ] ?? null ) ? '' : (string) $sellers[ $id_seller ]->get( 'commission' );
			$lines[]  = array(
				'id_order_detail' => $detail->id(),
				'id_seller'       => null === ( $sellers[ $id_seller ] ?? null ) ? 0 : $id_seller,
				'excl'            => (float) $detail->get( 'total_price_tax_excl' ),
				'incl'            => (float) $detail->get( 'total_price_tax_incl' ),
				'rate'            => SellerRules::commission_rate( $override, $category, $fallback ),
			);
		}

		return $lines;
	}

	/**
	 * Writes the parts and their lines.
	 *
	 * @param int                            $id_order Order.
	 * @param int                            $currency Currency.
	 * @param array<int,array<string,mixed>> $parts    Commission::split() result.
	 * @throws RuntimeException When a row cannot be saved.
	 */
	private function write( int $id_order, int $currency, array $parts ): bool {
		foreach ( $parts as $id_seller => $part ) {
			$row = new SellerOrder(
				array(
					'id_order'          => $id_order,
					'id_seller'         => $id_seller,
					'id_currency'       => $currency,
					'products_tax_excl' => $part['products_excl'],
					'products_tax_incl' => $part['products_incl'],
					'discount_tax_excl' => $part['discount_excl'],
					'discount_tax_incl' => $part['discount_incl'],
					'shipping_tax_incl' => $part['shipping_incl'],
					'commission'        => $part['commission'],
					'earning'           => $part['earning'],
				)
			);
			if ( ! $row->save() ) {
				throw new RuntimeException( 'part of seller ' . (int) $id_seller );
			}
			foreach ( $part['lines'] as $id_detail => $line ) {
				$saved = ( new SellerOrderLine(
					array(
						'id_order_detail'   => $id_detail,
						'id_mp_order'       => $row->id(),
						'id_seller'         => $id_seller,
						'amount_tax_excl'   => $line['excl'],
						'amount_tax_incl'   => $line['incl'],
						'discount_tax_excl' => $line['discount_excl'],
						'discount_tax_incl' => $line['discount_incl'],
						'rate'              => $line['rate'],
						'commission'        => $line['commission'],
						'earning'           => $line['earning'],
					)
				) )->save();
				if ( ! $saved ) {
					throw new RuntimeException( 'line ' . (int) $id_detail );
				}
			}
		}

		return true;
	}

	/**
	 * Follows a new order status: cancelled / refunded / payment error cancel the parts; the settle status (delivered by
	 * default) marks them delivered and starts the waiting days before the money can be paid out.
	 *
	 * @param Order $order    Order.
	 * @param int   $id_state New status.
	 */
	public function follow_state( Order $order, int $id_state ): void {
		$cancelling = array( (int) $this->config->get( 'BS_OS_CANCELED', '5' ), (int) $this->config->get( 'BS_OS_REFUND', '6' ), (int) $this->config->get( 'BS_OS_ERROR', '7' ) );
		$settle     = (int) $this->config->get( 'BS_MP_SETTLE_STATE', '4' );
		foreach ( SellerOrder::for_order( $order->id() ) as $part ) {
			$status = (string) $part->get( 'status' );
			if ( in_array( $id_state, $cancelling, true ) ) {
				$part->set( 'status', SellerOrder::CANCELLED );
			} elseif ( $id_state === $settle && SellerOrder::CANCELLED !== $status ) {
				$part->set( 'status', SellerOrder::DELIVERED );
				$part->set( 'date_settle', Balance::settle_date( current_time( 'mysql' ), (int) $this->config->get( 'BS_MP_SETTLE_DAYS', '14' ) ) );
			} else {
				continue;
			}
			if ( ! $part->save() ) {
				Log::write( 'Order ' . $order->id() . ': the part of seller ' . (int) $part->get( 'id_seller' ) . ' did not follow status ' . $id_state . '.' );
			}
		}
	}

	/**
	 * A credit slip: the refunded lines and shipping come off the sellers' earnings (the commission on what was
	 * refunded goes back to them).
	 *
	 * @param OrderSlip $slip  New slip.
	 * @param Order     $order Its order.
	 */
	public function refund( OrderSlip $slip, Order $order ): void {
		$parts = SellerOrder::for_order( $order->id() );
		if ( array() === $parts ) {
			return;
		}
		$precision = OrderPresenter::precision( (int) $order->get( 'id_currency' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the slip's lines just written.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_order_detail, amount_tax_excl, amount_tax_incl FROM %i WHERE id_order_slip = %d', $this->db->prefix . 'bs_store_order_slip_detail', $slip->id() ), ARRAY_A );
		$back = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$taken = $this->refund_line( (int) $row['id_order_detail'], (float) $row['amount_tax_excl'], (float) $row['amount_tax_incl'], $precision );
			if ( null !== $taken ) {
				$back[ $taken['id_mp_order'] ][] = $taken;
			}
		}
		foreach ( $parts as $part ) {
			$shipping = Commission::shipping_refund( (float) $slip->get( 'total_shipping_tax_incl' ), (float) $part->get( 'shipping_tax_incl' ), (float) $order->get( 'total_shipping_tax_incl' ), $precision );
			$taken    = $back[ $part->id() ] ?? array();
			if ( 0.0 === $shipping && array() === $taken ) {
				continue;
			}
			$part->set( 'commission', round( (float) $part->get( 'commission' ) - array_sum( array_column( $taken, 'commission' ) ), $precision ) );
			$part->set( 'earning', round( max( 0.0, (float) $part->get( 'earning' ) - array_sum( array_column( $taken, 'earning' ) ) - $shipping ), $precision ) );
			$part->set( 'refunded_tax_incl', round( (float) $part->get( 'refunded_tax_incl' ) + array_sum( array_column( $taken, 'refunded' ) ) + $shipping, $precision ) );
			if ( ! $part->save() ) {
				Log::write( 'Credit slip ' . $slip->id() . ': the part of seller ' . (int) $part->get( 'id_seller' ) . ' was not reduced.' );
			}
		}
	}

	/**
	 * Takes one refunded line off a seller's line; null when the line is the shop's own.
	 *
	 * @param int   $id_detail Order line.
	 * @param float $excl      Refunded, tax excluded.
	 * @param float $incl      Refunded, tax included.
	 * @param int   $precision Decimals.
	 * @return array{id_mp_order:int,commission:float,earning:float,refunded:float}|null
	 */
	private function refund_line( int $id_detail, float $excl, float $incl, int $precision ): ?array {
		$line = SellerOrderLine::paginate(
			array(
				'where'    => array( 'id_order_detail' => $id_detail ),
				'per_page' => 1,
			)
		)['rows'][0] ?? null;
		if ( null === $line ) {
			return null;
		}
		$taken = Commission::refund(
			array(
				'rate'       => (float) $line->get( 'rate' ),
				'commission' => (float) $line->get( 'commission' ),
				'earning'    => (float) $line->get( 'earning' ),
			),
			$excl,
			$incl,
			$precision
		);
		$line->set( 'commission', round( (float) $line->get( 'commission' ) - $taken['commission'], $precision ) );
		$line->set( 'earning', round( (float) $line->get( 'earning' ) - $taken['earning'], $precision ) );
		$line->set( 'refunded_tax_incl', round( (float) $line->get( 'refunded_tax_incl' ) + $incl, $precision ) );
		if ( ! $line->save() ) {
			Log::write( 'Order line ' . $id_detail . ' was not reduced by a credit slip.' );
		}

		return $taken + array(
			'id_mp_order' => (int) $line->get( 'id_mp_order' ),
			'refunded'    => $incl,
		);
	}

	/**
	 * The seller marks their part shipped; the customer gets an email with the tracking number.
	 *
	 * @param SellerOrder $part     Seller's part (ownership checked by the caller).
	 * @param string      $tracking Tracking number ('' when there is none).
	 * @return string '' when done, else the reason.
	 */
	public function ship( SellerOrder $part, string $tracking ): string {
		if ( SellerOrder::NEW !== $part->get( 'status' ) ) {
			return __( 'Only new orders can be marked as shipped.', 'bs-store-marketplace' );
		}
		$part->set( 'tracking_number', mb_substr( $tracking, 0, 64 ) );
		$part->set( 'status', SellerOrder::SHIPPED );
		$part->set( 'date_shipped', current_time( 'mysql' ) );
		if ( array() !== $part->validate() ) {
			return __( 'The tracking number may not hold < > ; { }.', 'bs-store-marketplace' );
		}
		if ( ! $part->save() ) {
			return __( 'The order could not be saved. Please try again.', 'bs-store-marketplace' );
		}
		$this->mail_shipped( $part );

		return '';
	}

	/**
	 * Lines, buyer and delivery address of a seller's part, as the seller sees them.
	 *
	 * @param SellerOrder $part Seller's part (ownership checked by the caller).
	 * @return array<string,mixed>
	 */
	public function view( SellerOrder $part ): array {
		$order    = Order::find( (int) $part->get( 'id_order' ) );
		$currency = (int) $part->get( 'id_currency' );
		$lines    = array();
		foreach ( SellerOrderLine::for_part( $part->id() ) as $line ) {
			$detail  = OrderDetail::find( (int) $line->get( 'id_order_detail' ) );
			$lines[] = array(
				'name'       => null === $detail ? '' : wp_strip_all_tags( (string) $detail->get( 'product_name' ) ),
				'quantity'   => null === $detail ? 0 : (int) $detail->get( 'product_quantity' ),
				'total'      => OrderPresenter::money( (float) $line->get( 'amount_tax_incl' ), $currency ),
				'rate'       => (float) $line->get( 'rate' ),
				'commission' => OrderPresenter::money( (float) $line->get( 'commission' ), $currency ),
				'earning'    => OrderPresenter::money( (float) $line->get( 'earning' ), $currency ),
				'refunded'   => OrderPresenter::money( (float) $line->get( 'refunded_tax_incl' ), $currency ),
			);
		}
		$customer = null === $order ? null : Customer::find( (int) $order->get( 'id_customer' ) );

		return array(
			'id_order'   => (int) $part->get( 'id_order' ),
			'reference'  => null === $order ? '' : (string) $order->get( 'reference' ),
			'date'       => null === $order ? '' : (string) $order->get( 'date_add' ),
			'status'     => (string) $part->get( 'status' ),
			'tracking'   => (string) $part->get( 'tracking_number' ),
			'buyer'      => null === $customer ? '' : trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
			'address'    => null === $order ? array() : OrderPresenter::address_lines( Address::find( (int) $order->get( 'id_address_delivery' ) ) ),
			'lines'      => $lines,
			'shipping'   => OrderPresenter::money( (float) $part->get( 'shipping_tax_incl' ), $currency ),
			'commission' => OrderPresenter::money( (float) $part->get( 'commission' ), $currency ),
			'earning'    => OrderPresenter::money( (float) $part->get( 'earning' ), $currency ),
			'refunded'   => OrderPresenter::money( (float) $part->get( 'refunded_tax_incl' ), $currency ),
		);
	}

	/**
	 * "New order" email to one seller with only their lines.
	 *
	 * @param Order         $order     Order.
	 * @param int           $id_seller Seller.
	 * @param OrderDetail[] $details   Every line of the order.
	 */
	private function mail_new_order( Order $order, int $id_seller, array $details ): void {
		$seller = Seller::find( $id_seller );
		$part   = SellerOrder::of( $order->id(), $id_seller );
		if ( null === $seller || null === $part ) {
			return;
		}
		$mine  = array_map( static fn( SellerOrderLine $l ): int => (int) $l->get( 'id_order_detail' ), SellerOrderLine::for_part( $part->id() ) );
		$table = array();
		foreach ( $details as $detail ) {
			if ( in_array( $detail->id(), $mine, true ) ) {
				$table[ wp_strip_all_tags( (string) $detail->get( 'product_name' ) ) ] = (int) $detail->get( 'product_quantity' ) . ' × ' . OrderPresenter::money( (float) $detail->get( 'unit_price_tax_incl' ), (int) $order->get( 'id_currency' ) );
			}
		}
		$table[ __( 'Your earning', 'bs-store-marketplace' ) ] = OrderPresenter::money( (float) $part->get( 'earning' ), (int) $order->get( 'id_currency' ) );
		$this->mailer->send(
			(string) $seller->get( 'email' ),
			/* translators: %s: order reference. */
			sprintf( __( 'New order %s', 'bs-store-marketplace' ), (string) $order->get( 'reference' ) ),
			array( __( 'A customer ordered your products. Please send them and mark the order as shipped in your shop.', 'bs-store-marketplace' ) ),
			$table,
			array(
				'url'   => add_query_arg( 'id', $order->id(), bs_store_links()->page( 'seller/order' ) ),
				'label' => __( 'Open the order', 'bs-store-marketplace' ),
			)
		);
	}

	/**
	 * Tells the customer that a seller sent their part.
	 *
	 * @param SellerOrder $part Shipped part.
	 */
	private function mail_shipped( SellerOrder $part ): void {
		$order    = Order::find( (int) $part->get( 'id_order' ) );
		$customer = null === $order ? null : Customer::find( (int) $order->get( 'id_customer' ) );
		$seller   = Seller::find( (int) $part->get( 'id_seller' ) );
		if ( null === $customer || null === $seller ) {
			return;
		}
		$details = array( __( 'Shop', 'bs-store-marketplace' ) => (string) $seller->get( 'shop_name' ) );
		if ( '' !== (string) $part->get( 'tracking_number' ) ) {
			$details[ __( 'Tracking number', 'bs-store-marketplace' ) ] = (string) $part->get( 'tracking_number' );
		}
		$this->mailer->send(
			(string) $customer->get( 'email' ),
			/* translators: %s: order reference. */
			sprintf( __( 'Part of your order %s has been shipped', 'bs-store-marketplace' ), (string) $order->get( 'reference' ) ),
			/* translators: %s: shop name. */
			array( sprintf( __( '%s has sent the products of your order that it sells.', 'bs-store-marketplace' ), (string) $seller->get( 'shop_name' ) ) ),
			$details
		);
	}
}
