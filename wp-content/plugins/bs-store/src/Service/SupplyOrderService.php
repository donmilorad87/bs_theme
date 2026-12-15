<?php
/**
 * Supply orders: prices of the lines and the order, state changes, and receiving goods into the warehouse.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\SupplyOrder;
use BlazingSun\Store\Model\SupplyOrderDetail;
use BlazingSun\Store\Model\SupplyOrderHistory;
use BlazingSun\Store\Model\SupplyOrderReceiptHistory;
use BlazingSun\Store\Model\SupplyOrderState;
use BlazingSun\Store\Model\Warehouse;

/**
 * States follow the flags of supply_order_state (editable, delivery_note, pending_receipt, receipt_state, enclosed), as in thirty bees.
 */
final class SupplyOrderService {

	/** State ids of the seeded states that receiving goods moves to. */
	public const STATE_RECEIVED_PART = 4;
	public const STATE_RECEIVED_ALL  = 5;

	/**
	 * Constructor.
	 *
	 * @param Configuration     $config  Store settings.
	 * @param StockManager      $manager Warehouse stock.
	 * @param StockService|null $stock   Shop quantities, synchronised after goods arrive.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly StockManager $manager,
		private readonly ?StockService $stock = null
	) {}

	/**
	 * Prices of one line, six decimals.
	 *
	 * @param float $unit_price_te Unit price without tax.
	 * @param int   $quantity      Quantity ordered.
	 * @param float $discount_rate Line discount in percent.
	 * @param float $tax_rate      Tax rate in percent.
	 * @return array<string,float>
	 */
	public static function line_prices( float $unit_price_te, int $quantity, float $discount_rate, float $tax_rate ): array {
		$price    = round( $unit_price_te * $quantity, 6 );
		$discount = $discount_rate > 0 ? round( $price * $discount_rate / 100, 6 ) : 0.0;
		$net      = round( $price - $discount, 6 );
		$tax      = round( $net * $tax_rate / 100, 6 );

		return array(
			'price_te'                      => $price,
			'discount_value_te'             => $discount,
			'price_with_discount_te'        => $net,
			'tax_value'                     => $tax,
			'price_ti'                      => round( $net + $tax, 6 ),
			'price_with_order_discount_te'  => $net,
			'tax_value_with_order_discount' => $tax,
			'tax_rate'                      => $tax_rate,
		);
	}

	/**
	 * Applies the order discount to every line and adds the totals up.
	 *
	 * @param array<int,array<string,float>> $lines         Results of line_prices().
	 * @param float                          $discount_rate Order discount in percent.
	 * @return array{lines:array<int,array<string,float>>,total_te:float,total_with_discount_te:float,total_tax:float,total_ti:float,discount_value_te:float}
	 */
	public static function order_totals( array $lines, float $discount_rate ): array {
		$totals = array(
			'total_te'               => 0.0,
			'total_with_discount_te' => 0.0,
			'total_tax'              => 0.0,
		);
		foreach ( $lines as $i => $line ) {
			if ( $discount_rate > 0 ) {
				$line['price_with_order_discount_te']  = round( $line['price_with_discount_te'] - $line['price_with_discount_te'] * $discount_rate / 100, 6 );
				$line['tax_value_with_order_discount'] = round( $line['price_with_order_discount_te'] * $line['tax_rate'] / 100, 6 );
				$lines[ $i ]                           = $line;
			}
			$totals['total_te']               += $line['price_with_discount_te'];
			$totals['total_with_discount_te'] += $line['price_with_order_discount_te'];
			$totals['total_tax']              += $line['tax_value_with_order_discount'];
		}
		$totals = array_map( static fn( float $v ): float => round( $v, 6 ), $totals );

		return array( 'lines' => $lines ) + $totals + array(
			'total_ti'          => round( $totals['total_with_discount_te'] + $totals['total_tax'], 6 ),
			'discount_value_te' => round( $totals['total_te'] - $totals['total_with_discount_te'], 6 ),
		);
	}

	/**
	 * States an order may move to from its current one. A closed order (enclosed) stays closed.
	 *
	 * @param int                            $current Current state id.
	 * @param array<int,array<string,mixed>> $states  supply_order_state rows.
	 * @return int[]
	 */
	public static function next_states( int $current, array $states ): array {
		$by_id = array_column( $states, null, 'id_supply_order_state' );
		$from  = $by_id[ $current ] ?? null;
		if ( null === $from || 1 === (int) $from['enclosed'] ) {
			return array();
		}
		$next = array();
		foreach ( $by_id as $id => $to ) {
			$f = static fn( string $flag ): bool => 1 === (int) $to[ $flag ];
			if ( (int) $id === $current ) {
				continue;
			}
			if ( 1 === (int) $from['editable'] ) {
				$ok = $f( 'editable' ) || $f( 'delivery_note' ) || $f( 'enclosed' );
			} elseif ( 1 === (int) $from['delivery_note'] || 1 === (int) $from['pending_receipt'] ) {
				$ok = ( ! $f( 'delivery_note' ) && ! $f( 'editable' ) ) || $f( 'enclosed' );
			} else {
				$ok = $f( 'receipt_state' ) && (int) $id > $current;
			}
			if ( $ok ) {
				$next[] = (int) $id;
			}
		}

		return $next;
	}

	/**
	 * States an order may move to, read from the supply_order_state table.
	 *
	 * @param int $current Current state id.
	 * @return int[]
	 */
	public static function next_state_ids( int $current ): array {
		$rows = array_map( static fn( SupplyOrderState $s ): array => array( 'id_supply_order_state' => $s->id() ) + self::flags( $s ), SupplyOrderState::paginate( array( 'per_page' => 100 ) )['rows'] );

		return self::next_states( $current, $rows );
	}

	/**
	 * State after goods arrived: received completely when every line has all it expected.
	 *
	 * @param array<int,array{0:int,1:int}> $lines Quantity expected, quantity received.
	 */
	public static function state_after_receipt( array $lines ): int {
		foreach ( $lines as $line ) {
			if ( $line[1] < $line[0] ) {
				return self::STATE_RECEIVED_PART;
			}
		}

		return self::STATE_RECEIVED_ALL;
	}

	/**
	 * Recomputes and saves the prices of every line and the totals of the order.
	 *
	 * @param SupplyOrder $order Order.
	 */
	public function recalculate( SupplyOrder $order ): bool {
		$details = $this->details( $order );
		$lines   = array();
		foreach ( $details as $detail ) {
			$lines[] = self::line_prices( (float) $detail->get( 'unit_price_te' ), (int) $detail->get( 'quantity_expected' ), (float) $detail->get( 'discount_rate' ), (float) $detail->get( 'tax_rate' ) );
		}
		$totals = self::order_totals( $lines, (float) $order->get( 'discount_rate' ) );
		$done   = true;
		foreach ( $details as $i => $detail ) {
			foreach ( $totals['lines'][ $i ] as $column => $value ) {
				$detail->set( $column, $value );
			}
			$done = $detail->save() && $done;
		}
		foreach ( array( 'total_te', 'total_with_discount_te', 'total_tax', 'total_ti', 'discount_value_te' ) as $column ) {
			$order->set( $column, $totals[ $column ] );
		}

		return $order->save() && $done;
	}

	/**
	 * Moves an order to another state. "Received completely" receives every quantity still missing.
	 *
	 * @param SupplyOrder $order    Order.
	 * @param int         $state_id New state.
	 * @return string Empty when done, else a reason: not_allowed | no_products | failed.
	 */
	public function change_state( SupplyOrder $order, int $state_id ): string {
		if ( ! in_array( $state_id, self::next_state_ids( (int) $order->get( 'id_supply_order_state' ) ), true ) ) {
			return 'not_allowed';
		}
		$to      = self::flags( SupplyOrderState::find( $state_id ) );
		$details = $this->details( $order );
		if ( array() === $details && ! $to['enclosed'] ) {
			return 'no_products';
		}
		if ( $to['receipt_state'] && $to['enclosed'] ) {
			$missing = array();
			foreach ( $details as $detail ) {
				$missing[ $detail->id() ] = max( 0, (int) $detail->get( 'quantity_expected' ) - (int) $detail->get( 'quantity_received' ) );
			}

			// Receiving everything that is missing ends in "received completely" by itself.
			return $this->apply_receipt( $order, $details, $missing ) ? '' : 'failed';
		}
		$order->set( 'id_supply_order_state', $state_id );
		$done = $order->save() && $this->history( $order );
		// Goods on the way count in the real quantity, so the shop quantities follow the state.
		$this->synchronize( $details );

		return $done ? '' : 'failed';
	}

	/**
	 * Receives goods: each quantity goes into the order's warehouse at the line's unit price (converted to the warehouse's currency).
	 *
	 * @param SupplyOrder     $order      Order, in a state waiting for receipt.
	 * @param array<int,int>  $quantities Line id => quantity received now.
	 */
	public function receive( SupplyOrder $order, array $quantities ): bool {
		$state = self::flags( SupplyOrderState::find( (int) $order->get( 'id_supply_order_state' ) ) );
		if ( ! $state['pending_receipt'] && ! $state['receipt_state'] ) {
			return false;
		}

		return $this->apply_receipt( $order, $this->details( $order ), $quantities );
	}

	/**
	 * Puts the received quantities into the warehouse, then sets the state from what is still missing.
	 *
	 * @param SupplyOrder         $order      Order.
	 * @param SupplyOrderDetail[] $details    Its lines.
	 * @param array<int,int>      $quantities Line id => quantity received now.
	 */
	private function apply_receipt( SupplyOrder $order, array $details, array $quantities ): bool {
		$warehouse = Warehouse::find( (int) $order->get( 'id_warehouse' ) );
		if ( null === $warehouse ) {
			return false;
		}
		$done = true;
		foreach ( $details as $detail ) {
			$quantity = (int) ( $quantities[ $detail->id() ] ?? 0 );
			if ( $quantity > 0 ) {
				$done = $this->receive_line( $order, $warehouse, $detail, $quantity ) && $done;
			}
		}
		$lines = array_map( static fn( SupplyOrderDetail $d ): array => array( (int) $d->get( 'quantity_expected' ), (int) $d->get( 'quantity_received' ) ), $details );
		$order->set( 'id_supply_order_state', self::state_after_receipt( $lines ) );
		$done = $order->save() && $this->history( $order ) && $done;
		$this->synchronize( $details );

		return $done;
	}

	/**
	 * Lines of an order.
	 *
	 * @param SupplyOrder $order Order.
	 * @return SupplyOrderDetail[]
	 */
	public function details( SupplyOrder $order ): array {
		if ( 0 === $order->id() ) {
			return array();
		}

		return SupplyOrderDetail::paginate(
			array(
				'where'    => array( 'id_supply_order' => $order->id() ),
				'per_page' => 1000,
			)
		)['rows'];
	}

	/**
	 * Receives one line.
	 *
	 * @param SupplyOrder       $order     Order.
	 * @param Warehouse         $warehouse Its warehouse.
	 * @param SupplyOrderDetail $detail    Line.
	 * @param int               $quantity  Quantity received now.
	 */
	private function receive_line( SupplyOrder $order, Warehouse $warehouse, SupplyOrderDetail $detail, int $quantity ): bool {
		$price   = StockManager::convert_price( (float) $detail->get( 'unit_price_te' ), (int) $order->get( 'id_currency' ), (int) $warehouse->get( 'id_currency' ) );
		$product = (int) $detail->get( 'id_product' );
		$combo   = (int) $detail->get( 'id_product_attribute' );
		if ( ! $this->manager->add_product( $product, $combo, $warehouse, $quantity, (int) $this->config->get( 'BS_STOCK_MVT_SUPPLY_ORDER', '8' ), $price, true, $order->id() ) ) {
			return false;
		}
		$detail->set( 'quantity_received', (int) $detail->get( 'quantity_received' ) + $quantity );
		$receipt = new SupplyOrderReceiptHistory(
			array(
				'id_supply_order_detail' => $detail->id(),
				'id_employee'            => get_current_user_id(),
				'id_supply_order_state'  => (int) $order->get( 'id_supply_order_state' ),
				'quantity'               => $quantity,
			)
		);

		return $detail->save() && $receipt->save();
	}

	/**
	 * Recomputes the shop quantities of the products of an order.
	 *
	 * @param SupplyOrderDetail[] $details Lines.
	 */
	private function synchronize( array $details ): void {
		if ( null === $this->stock ) {
			return;
		}
		foreach ( array_unique( array_map( static fn( SupplyOrderDetail $d ): int => (int) $d->get( 'id_product' ), $details ) ) as $product_id ) {
			$this->stock->synchronize( $product_id );
		}
	}

	/**
	 * Writes the order's current state into its history (also called once when an order is created).
	 *
	 * @param SupplyOrder $order Order.
	 */
	public function history( SupplyOrder $order ): bool {
		return ( new SupplyOrderHistory(
			array(
				'id_supply_order' => $order->id(),
				'id_employee'     => get_current_user_id(),
				'id_state'        => (int) $order->get( 'id_supply_order_state' ),
			)
		) )->save();
	}

	/**
	 * Flags of a state; all off for a missing one.
	 *
	 * @param SupplyOrderState|null $state State.
	 * @return array<string,bool>
	 */
	private static function flags( ?SupplyOrderState $state ): array {
		$flags = array();
		foreach ( array( 'editable', 'delivery_note', 'pending_receipt', 'receipt_state', 'enclosed' ) as $flag ) {
			$flags[ $flag ] = null !== $state && 1 === (int) $state->get( $flag );
		}

		return $flags;
	}
}
