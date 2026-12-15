<?php
/**
 * What the orders mean for the stock screens: units ordered and not shipped, units sold in a period.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\OrderDetail;
use wpdb;

/**
 * The two callables StockManager (customer orders not shipped) and StockReportsPage (sales of the last N days)
 * take. Combination 0 counts every combination of the product, as StockManager::physical_quantity() does.
 */
final class OrderStock {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Units in orders that hold stock (not cancelled, no payment error) and have not left the warehouse yet.
	 * Signature of StockManager's $client_orders: fn( product, combination, warehouse ids ): int.
	 *
	 * @param int   $id_product           Product.
	 * @param int   $id_product_attribute Combination, 0 for all.
	 * @param int[] $warehouse_ids        Warehouses the lines ship from; empty for all.
	 */
	public function client_orders( int $id_product, int $id_product_attribute = 0, array $warehouse_ids = array() ): int {
		return $this->units( 'o.stock_reserved = 1 AND o.stock_shipped = 0', array(), $id_product, $id_product_attribute, $warehouse_ids );
	}

	/**
	 * Units sold in valid orders of the last days.
	 * Signature of the $sales callable of the stock coverage report: fn( product, combination, days, warehouse ): int.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination, 0 for all.
	 * @param int $days                 Period in days.
	 * @param int $id_warehouse         Warehouse, 0 for all.
	 */
	public function sales( int $id_product, int $id_product_attribute, int $days, int $id_warehouse = 0 ): int {
		$since = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) . ' UTC' ) - max( 0, $days ) * 86400 );

		return $this->units( 'o.valid = 1 AND o.date_add >= %s', array( $since ), $id_product, $id_product_attribute, $id_warehouse > 0 ? array( $id_warehouse ) : array() );
	}

	/**
	 * Units of order lines matching a condition on the order.
	 *
	 * @param string                $condition Condition on the order (alias o), placeholders only.
	 * @param array<int,int|string> $params    Its values.
	 * @param int                   $id_product           Product.
	 * @param int                   $id_product_attribute Combination, 0 for all.
	 * @param int[]                 $warehouse_ids        Warehouses; empty for all.
	 */
	private function units( string $condition, array $params, int $id_product, int $id_product_attribute, array $warehouse_ids ): int {
		$sql  = "SELECT COALESCE(SUM(d.product_quantity - d.product_quantity_refunded), 0) FROM %i d JOIN %i o ON o.id_order = d.id_order WHERE {$condition} AND d.product_id = %d";
		$args = array_merge( array( OrderDetail::table(), Order::table() ), $params, array( $id_product ) );
		if ( $id_product_attribute > 0 ) {
			$sql   .= ' AND d.product_attribute_id = %d';
			$args[] = $id_product_attribute;
		}
		$warehouse_ids = array_values( array_filter( array_map( 'intval', $warehouse_ids ) ) );
		if ( array() !== $warehouse_ids ) {
			$sql .= ' AND d.id_warehouse IN (' . implode( ', ', array_fill( 0, count( $warehouse_ids ), '%d' ) ) . ')';
			$args = array_merge( $args, $warehouse_ids );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $sql holds only placeholders and fixed text.
		return (int) $this->db->get_var( $this->db->prepare( $sql, ...$args ) );
	}
}
