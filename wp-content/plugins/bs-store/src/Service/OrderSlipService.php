<?php
/**
 * Credit slips: money given back for returned or refunded lines and shipping.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderSlip;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * thirty bees' partial refund: chosen quantities of lines plus part or all of the shipping. Optionally the products go
 * back into stock (lines not on warehouse stock; warehouse stock is put back through the stock screens) and the
 * amount becomes a voucher for the customer (when the store has Model\CartRule).
 */
final class OrderSlipService {

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db     WordPress database object.
	 * @param StockService      $stock  Quantities.
	 * @param OrderStateService $states Order lines.
	 * @param OrderMailer       $mailer Emails.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly StockService $stock,
		private readonly OrderStateService $states,
		private readonly OrderMailer $mailer
	) {}

	/**
	 * Makes a credit slip.
	 *
	 * @param Order          $order         Order.
	 * @param array<int,int> $quantities    id_order_detail => quantity given back.
	 * @param float          $shipping_incl Shipping given back, with tax.
	 * @param bool           $restock       Put the products back into stock.
	 * @param bool           $voucher       Give the amount as a voucher.
	 * @throws RuntimeException With a message for the shop when the slip is not valid or could not be saved.
	 */
	public function create( Order $order, array $quantities, float $shipping_incl, bool $restock, bool $voucher ): OrderSlip {
		$lines = array();
		foreach ( $this->states->details( $order ) as $detail ) {
			$lines[ $detail->id() ] = array(
				'detail'                    => $detail,
				'unit_price_tax_excl'       => (float) $detail->get( 'unit_price_tax_excl' ),
				'unit_price_tax_incl'       => (float) $detail->get( 'unit_price_tax_incl' ),
				'product_quantity'          => (int) $detail->get( 'product_quantity' ),
				'product_quantity_refunded' => (int) $detail->get( 'product_quantity_refunded' ),
			);
		}
		try {
			$amounts = OrderMath::slip_amounts( $lines, $quantities, $shipping_incl, (float) $order->get( 'carrier_tax_rate' ), $this->shipping_left( $order ), OrderPresenter::precision( (int) $order->get( 'id_currency' ) ) );
		} catch ( \InvalidArgumentException $e ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'Check the quantities and the shipping amount: they are more than can still be refunded, or nothing is selected.', 'bs-store' ), 0, $e );
		}
		try {
			$slip = Transaction::run( $this->db, fn(): OrderSlip => $this->write( $order, $lines, $amounts, $restock, $shipping_incl > 0 ) );
		} catch ( Throwable $e ) {
			self::log( 'Credit slip for order ' . $order->id() . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new RuntimeException( esc_html__( 'The credit slip could not be saved. Please try again.', 'bs-store' ), 0, $e );
		}
		$code = $voucher ? $this->voucher( $order, $slip ) : '';
		$this->mailer->credit_slip( $order, $slip, $code );
		do_action( 'bs_store_order_slip_created', $slip, $order );

		return $slip;
	}

	/**
	 * Shipping that can still be given back, with tax.
	 *
	 * @param Order $order Order.
	 */
	public function shipping_left( Order $order ): float {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$given = (float) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(SUM(total_shipping_tax_incl), 0) FROM %i WHERE id_order = %d', OrderSlip::table(), $order->id() ) );

		return max( 0.0, round( (float) $order->get( 'total_shipping_tax_incl' ) - $given, 6 ) );
	}

	/**
	 * Writes the slip, its lines and the refunded quantities; restocks.
	 *
	 * @param Order                            $order    Order.
	 * @param array<int,array<string,mixed>>   $lines    Order lines by id.
	 * @param array<string,mixed>              $amounts  OrderMath::slip_amounts().
	 * @param bool                             $restock  Put back into stock.
	 * @param bool                             $shipping Whether shipping is given back.
	 */
	private function write( Order $order, array $lines, array $amounts, bool $restock, bool $shipping ): OrderSlip {
		$slip = new OrderSlip(
			array(
				'conversion_rate'         => (float) $order->get( 'conversion_rate' ),
				'id_customer'             => (int) $order->get( 'id_customer' ),
				'id_order'                => $order->id(),
				'total_products_tax_excl' => $amounts['products_excl'],
				'total_products_tax_incl' => $amounts['products_incl'],
				'total_shipping_tax_excl' => $amounts['shipping_excl'],
				'total_shipping_tax_incl' => $amounts['shipping_incl'],
				'shipping_cost'           => $shipping ? 1 : 0,
				'amount'                  => $amounts['products_incl'],
				'shipping_cost_amount'    => $amounts['shipping_incl'],
				'partial'                 => 1,
			)
		);
		if ( ! $slip->save() ) {
			throw new RuntimeException( 'slip' );
		}
		foreach ( $amounts['lines'] as $id => $line ) {
			$detail = $lines[ $id ]['detail'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $this->db->query( $this->db->prepare( 'INSERT INTO %i (id_order_slip, id_order_detail, product_quantity, unit_price_tax_excl, unit_price_tax_incl, total_price_tax_excl, total_price_tax_incl, amount_tax_excl, amount_tax_incl) VALUES (%d, %d, %d, %f, %f, %f, %f, %f, %f)', $this->db->prefix . 'bs_store_order_slip_detail', $slip->id(), $id, $line['quantity'], $line['unit_excl'], $line['unit_incl'], $line['total_excl'], $line['total_incl'], $line['total_excl'], $line['total_incl'] ) );
			$detail->set( 'product_quantity_refunded', (int) $detail->get( 'product_quantity_refunded' ) + $line['quantity'] );
			$back = $restock && ! $this->stock->depends_on_stock( (int) $detail->get( 'product_id' ) );
			if ( $back ) {
				$detail->set( 'product_quantity_reinjected', (int) $detail->get( 'product_quantity_reinjected' ) + $line['quantity'] );
				$done = $done && $this->stock->update_quantity( (int) $detail->get( 'product_id' ), (int) $detail->get( 'product_attribute_id' ), $line['quantity'] );
			}
			if ( ! $done || ! $detail->save() ) {
				throw new RuntimeException( 'slip line ' . (int) $id );
			}
		}

		return $slip;
	}

	/**
	 * Turns the slip amount into a single-use voucher for the customer; '' when the store has no vouchers or it failed.
	 *
	 * @param Order     $order Order.
	 * @param OrderSlip $slip  Slip.
	 */
	private function voucher( Order $order, OrderSlip $slip ): string {
		$class = '\\BlazingSun\\Store\\Model\\CartRule';
		if ( ! class_exists( $class ) ) {
			return '';
		}
		$code = 'V' . strtoupper( wp_generate_password( 8, false, false ) );
		/* translators: %d: credit slip number. */
		$name = sprintf( __( 'Credit slip #%d', 'bs-store' ), $slip->id() );
		$rule = new $class(
			array(
				'id_customer'        => (int) $order->get( 'id_customer' ),
				'date_from'          => current_time( 'mysql' ),
				'date_to'            => gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' +1 year' ) ),
				'quantity'           => 1,
				'quantity_per_user'  => 1,
				'code'               => $code,
				'reduction_amount'   => (float) $slip->get( 'amount' ) + (float) $slip->get( 'shipping_cost_amount' ),
				'reduction_tax'      => 1,
				'reduction_currency' => (int) $order->get( 'id_currency' ),
				'name'               => $name,
				'description'        => $name,
				'partial_use'        => 1,
				'highlight'          => 1,
				'active'             => 1,
			)
		);
		if ( ! $rule->save() ) {
			self::log( 'Voucher for credit slip ' . $slip->id() . ' could not be saved.' );
			return '';
		}

		return $code;
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What went wrong.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed refund must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
