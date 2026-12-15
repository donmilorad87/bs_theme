<?php
/**
 * Payments received for an order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderInvoice;
use BlazingSun\Store\Model\OrderPayment;
use wpdb;

/**
 * A payment belongs to the order reference (as in thirty bees) and, once there is an invoice, to that invoice too.
 * The order's total_paid_real is the sum of its payments.
 */
final class OrderPaymentService {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Records a payment (a negative amount records money paid back).
	 *
	 * @param Order  $order            Order; its total_paid_real is updated and saved.
	 * @param float  $amount           Amount, in the order's currency.
	 * @param string $method           Payment method name.
	 * @param string $transaction_id   Gateway's payment id, '' for none.
	 * @param int    $id_order_invoice Invoice paid, 0 = the order's latest invoice, if any.
	 */
	public function add( Order $order, float $amount, string $method, string $transaction_id = '', int $id_order_invoice = 0 ): ?OrderPayment {
		if ( 0.0 === round( $amount, 6 ) || $order->id() <= 0 ) {
			return null;
		}
		$payment = new OrderPayment(
			array(
				'order_reference' => (string) $order->get( 'reference' ),
				'id_currency'     => (int) $order->get( 'id_currency' ),
				'amount'          => round( $amount, 6 ),
				'payment_method'  => mb_substr( $method, 0, 255 ),
				'conversion_rate' => (float) $order->get( 'conversion_rate' ),
				'transaction_id'  => mb_substr( $transaction_id, 0, 254 ),
			)
		);
		if ( ! $payment->save() ) {
			return null;
		}
		$invoice = $id_order_invoice > 0 ? $id_order_invoice : $this->latest_invoice( $order->id() );
		if ( $invoice > 0 ) {
			$this->link( $invoice, $payment->id(), $order->id() );
		}
		$order->set( 'total_paid_real', round( (float) $order->get( 'total_paid_real' ) + $amount, 6 ) );

		return $order->save() ? $payment : null;
	}

	/**
	 * Payments of an order, oldest first.
	 *
	 * @param Order $order Order.
	 * @return OrderPayment[]
	 */
	public function for_order( Order $order ): array {
		return OrderPayment::paginate(
			array(
				'where'    => array( 'order_reference' => (string) $order->get( 'reference' ) ),
				'per_page' => 500,
			)
		)['rows'];
	}

	/**
	 * Links every payment of the order to a new invoice.
	 *
	 * @param Order $order            Order.
	 * @param int   $id_order_invoice Invoice.
	 */
	public function link_all( Order $order, int $id_order_invoice ): bool {
		$done = true;
		foreach ( $this->for_order( $order ) as $payment ) {
			$done = $this->link( $id_order_invoice, $payment->id(), $order->id() ) && $done;
		}

		return $done;
	}

	/**
	 * Latest invoice of an order, 0 for none.
	 *
	 * @param int $id_order Order.
	 */
	private function latest_invoice( int $id_order ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT MAX(id_order_invoice) FROM %i WHERE id_order = %d', OrderInvoice::table(), $id_order ) );
	}

	/**
	 * Links a payment to an invoice.
	 *
	 * @param int $id_order_invoice Invoice.
	 * @param int $id_order_payment Payment.
	 * @param int $id_order         Order.
	 */
	private function link( int $id_order_invoice, int $id_order_payment, int $id_order ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->query( $this->db->prepare( 'INSERT IGNORE INTO %i (id_order_invoice, id_order_payment, id_order) VALUES (%d, %d, %d)', $this->db->prefix . 'bs_store_order_invoice_payment', $id_order_invoice, $id_order_payment, $id_order ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Linking payment ' . $id_order_payment . ' to invoice ' . $id_order_invoice . ' failed: ' . $this->db->last_error );
		}

		return $done;
	}
}
