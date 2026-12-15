<?php
/**
 * What an order status change sets off: the pure decision, without any database work.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * Rules (thirty bees' changeIdOrderState, made idempotent):
 * - Stock: an order holds its products from the moment it is placed until it is cancelled or ends in a payment error;
 *   going back to any other status takes them again. The order remembers whether it holds them (stock_reserved), so a
 *   repeated or reversed change never counts twice.
 * - Warehouse stock (advanced stock management) leaves the warehouse when the order gets a "shipped" status and comes
 *   back when it loses it (stock_shipped).
 * - "invoice" creates the invoice once; "delivery" gives the delivery slip number once, when there is an invoice.
 * - "paid" records a payment for what is still unpaid.
 * - "send_email" sends the status email when the status has a template.
 * - Setting the status the order already has changes nothing.
 */
final class OrderTransition {

	public const WAREHOUSE_REMOVE  = 'remove';
	public const WAREHOUSE_RESTORE = 'restore';

	/**
	 * Effects of a change.
	 *
	 * @param array<string,mixed>|null $old       Current status (id + flags), null for a new order.
	 * @param array<string,mixed>      $next      New status: id, template, logable, invoice, delivery, paid, shipped, send_email.
	 * @param array<string,mixed>      $order     stock_reserved, stock_shipped, invoice_number, delivery_number, rest_to_pay.
	 * @param int[]                    $releasing Statuses that give the stock back (cancelled, payment error).
	 * @return array{noop:bool,stock:int,warehouse:string,invoice:bool,delivery_slip:bool,payment:bool,email:bool,valid:int,delivery_date:bool}
	 */
	public static function effects( ?array $old, array $next, array $order, array $releasing ): array {
		$next_id = (int) $next['id'];
		if ( null !== $old && (int) $old['id'] === $next_id ) {
			return array(
				'noop'          => true,
				'stock'         => 0,
				'warehouse'     => '',
				'invoice'       => false,
				'delivery_slip' => false,
				'payment'       => false,
				'email'         => false,
				'valid'         => empty( $next['logable'] ) ? 0 : 1,
				'delivery_date' => false,
			);
		}
		$holds    = ! in_array( $next_id, array_map( 'intval', $releasing ), true );
		$reserved = ! empty( $order['stock_reserved'] );
		$shipped  = ! empty( $order['stock_shipped'] );
		$invoice  = ! empty( $next['invoice'] ) && (int) $order['invoice_number'] <= 0;

		return array(
			'noop'          => false,
			'stock'         => self::stock( $holds, $reserved ),
			'warehouse'     => self::warehouse( ! empty( $next['shipped'] ), $shipped ),
			'invoice'       => $invoice,
			'delivery_slip' => ! empty( $next['delivery'] ) && (int) $order['delivery_number'] <= 0 && ( $invoice || (int) $order['invoice_number'] > 0 ),
			'payment'       => ! empty( $next['paid'] ) && (float) $order['rest_to_pay'] > 0.0,
			'email'         => ! empty( $next['send_email'] ) && '' !== trim( (string) ( $next['template'] ?? '' ) ),
			'valid'         => empty( $next['logable'] ) ? 0 : 1,
			'delivery_date' => ! empty( $next['delivery'] ),
		);
	}

	/**
	 * Stock change: -1 takes the products, +1 gives them back, 0 nothing.
	 *
	 * @param bool $should_hold Whether the new status holds stock.
	 * @param bool $holds       Whether the order holds it now.
	 */
	private static function stock( bool $should_hold, bool $holds ): int {
		if ( $should_hold === $holds ) {
			return 0;
		}

		return $should_hold ? -1 : 1;
	}

	/**
	 * Warehouse change.
	 *
	 * @param bool $should_be_out Whether the new status is a shipped one.
	 * @param bool $is_out        Whether the products already left the warehouse.
	 */
	private static function warehouse( bool $should_be_out, bool $is_out ): string {
		if ( $should_be_out === $is_out ) {
			return '';
		}

		return $should_be_out ? self::WAREHOUSE_REMOVE : self::WAREHOUSE_RESTORE;
	}
}
