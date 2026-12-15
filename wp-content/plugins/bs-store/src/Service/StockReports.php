<?php
/**
 * Read-only lists of the stock screens: products under warehouse management, stock per warehouse, movements, stock status.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Every list is one page of rows plus the total, so the screens page through them.
 */
final class StockReports {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Products using warehouses, one row per product without combinations or per combination, with their stock in all warehouses.
	 *
	 * @param string $search   Part of the name or reference.
	 * @param int    $paged    Page, from 1.
	 * @param int    $per_page Rows per page.
	 * @return array{rows:array<int,array<string,string>>,total:int}
	 */
	public function products( string $search, int $paged, int $per_page ): array {
		$t      = $this->tables();
		$where  = 'p.advanced_stock_management = 1';
		$params = array();
		if ( '' !== $search ) {
			$like   = '%' . $this->db->esc_like( $search ) . '%';
			$where .= ' AND (p.name LIKE %s OR p.reference LIKE %s OR pa.reference LIKE %s)';
			$params = array( $like, $like, $like );
		}
		$from = 'FROM %i p LEFT JOIN %i pa ON pa.id_product = p.id_product WHERE ' . $where;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $from holds only placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) ' . $from, $t['product'], $t['product_attribute'], ...$params ) );
		$sql   = 'SELECT p.id_product, COALESCE(pa.id_product_attribute, 0) AS id_product_attribute, p.name, COALESCE(NULLIF(pa.reference, %s), p.reference) AS reference, ' . $this->label_sql( 'pa.id_product_attribute' ) . ' AS combination,'
			. ' (SELECT COALESCE(SUM(s.physical_quantity), 0) FROM %i s WHERE s.id_product = p.id_product AND s.id_product_attribute = COALESCE(pa.id_product_attribute, 0)) AS physical,'
			. ' (SELECT COALESCE(SUM(s.usable_quantity), 0) FROM %i s WHERE s.id_product = p.id_product AND s.id_product_attribute = COALESCE(pa.id_product_attribute, 0)) AS usable '
			. $from . ' ORDER BY p.name, pa.id_product_attribute LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $sql holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( $sql, '', $t['product_attribute_combination'], $t['attribute'], $t['stock'], $t['stock'], $t['product'], $t['product_attribute'], ...array_merge( $params, array( $per_page, ( $paged - 1 ) * $per_page ) ) ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Name and combination of one product.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @return array<string,string>|null name, reference, combination; null when the product does not exist.
	 */
	public function product( int $id_product, int $id_product_attribute ): ?array {
		$t = $this->tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; the label fragment holds only placeholders.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT p.name, p.reference, p.wholesale_price, ' . $this->label_sql( '%d' ) . ' AS combination FROM %i p WHERE p.id_product = %d', $t['product_attribute_combination'], $t['attribute'], $id_product_attribute, $t['product'], $id_product ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Combinations of a product with their labels ("Red, XL").
	 *
	 * @param int $id_product Product.
	 * @return array<int,string> Combination id => label.
	 */
	public function combinations( int $id_product ): array {
		$t = $this->tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; the label fragment holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT pa.id_product_attribute, ' . $this->label_sql( 'pa.id_product_attribute' ) . ' AS label FROM %i pa WHERE pa.id_product = %d ORDER BY pa.id_product_attribute', $t['product_attribute_combination'], $t['attribute'], $t['product_attribute'], $id_product ), ARRAY_A );
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			/* translators: %d: combination id, shown when a combination has no attributes. */
			$list[ (int) $row['id_product_attribute'] ] = (string) ( $row['label'] ?? '' ) !== '' ? (string) $row['label'] : sprintf( __( 'Combination %d', 'bs-store' ), (int) $row['id_product_attribute'] );
		}

		return $list;
	}

	/**
	 * Stock of one product or combination in each warehouse (warehouses without stock too).
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 * @return array<int,array<string,string>> id_warehouse, reference, name, management_type, physical, usable, price_te.
	 */
	public function by_warehouse( int $id_product, int $id_product_attribute ): array {
		$t = $this->tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables, fresh on purpose.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT w.id_warehouse, w.reference, w.name, w.management_type, COALESCE(SUM(s.physical_quantity), 0) AS physical, COALESCE(SUM(s.usable_quantity), 0) AS usable, COALESCE(SUM(s.physical_quantity * s.price_te) / NULLIF(SUM(s.physical_quantity), 0), 0) AS price_te FROM %i w LEFT JOIN %i s ON s.id_warehouse = w.id_warehouse AND s.id_product = %d AND s.id_product_attribute = %d WHERE w.deleted = 0 GROUP BY w.id_warehouse ORDER BY w.name', $t['warehouse'], $t['stock'], $id_product, $id_product_attribute ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Stock movements, newest first.
	 *
	 * @param int $id_warehouse Only this warehouse (0 = all).
	 * @param int $id_reason    Only this reason (0 = all).
	 * @param int $paged        Page, from 1.
	 * @param int $per_page     Rows per page.
	 * @return array{rows:array<int,array<string,string>>,total:int}
	 */
	public function movements( int $id_warehouse, int $id_reason, int $paged, int $per_page ): array {
		$t    = $this->tables();
		$from = 'FROM %i m JOIN %i s ON s.id_stock = m.id_stock LEFT JOIN %i w ON w.id_warehouse = s.id_warehouse LEFT JOIN %i r ON r.id_stock_mvt_reason = m.id_stock_mvt_reason LEFT JOIN %i p ON p.id_product = s.id_product WHERE (%d = 0 OR s.id_warehouse = %d) AND (%d = 0 OR m.id_stock_mvt_reason = %d)';
		$args = array( $t['stock_mvt'], $t['stock'], $t['warehouse'], $t['stock_mvt_reason'], $t['product'], $id_warehouse, $id_warehouse, $id_reason, $id_reason );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $from holds only placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) ' . $from, ...$args ) );
		$sql   = 'SELECT m.id_stock_mvt, m.date_add, m.sign, m.physical_quantity, m.price_te, m.id_employee, m.id_order, m.id_supply_order, w.name AS warehouse, r.name AS reason, p.name AS product, s.id_product, s.id_product_attribute, ' . $this->label_sql( 's.id_product_attribute' ) . ' AS combination ' . $from . ' ORDER BY m.date_add DESC, m.id_stock_mvt DESC LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $sql holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( $sql, $t['product_attribute_combination'], $t['attribute'], ...array_merge( $args, array( $per_page, ( $paged - 1 ) * $per_page ) ) ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Stock per product and combination: quantities and value, in one warehouse or all.
	 *
	 * @param int $id_warehouse Warehouse (0 = all).
	 * @param int $paged        Page, from 1.
	 * @param int $per_page     Rows per page.
	 * @return array{rows:array<int,array<string,string>>,total:int}
	 */
	public function status( int $id_warehouse, int $paged, int $per_page ): array {
		$t     = $this->tables();
		$from  = 'FROM %i s LEFT JOIN %i p ON p.id_product = s.id_product WHERE (%d = 0 OR s.id_warehouse = %d)';
		$args  = array( $t['stock'], $t['product'], $id_warehouse, $id_warehouse );
		$group = ' GROUP BY s.id_product, s.id_product_attribute';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $from holds only placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM (SELECT 1 ' . $from . $group . ') x', ...$args ) );
		$sql   = 'SELECT s.id_product, s.id_product_attribute, p.name AS product, p.reference, ' . $this->label_sql( 's.id_product_attribute' ) . ' AS combination, SUM(s.physical_quantity) AS physical, SUM(s.usable_quantity) AS usable, SUM(s.physical_quantity * s.price_te) AS valuation ' . $from . $group . ' ORDER BY p.name, s.id_product_attribute LIMIT %d OFFSET %d';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $sql holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( $sql, $t['product_attribute_combination'], $t['attribute'], ...array_merge( $args, array( $per_page, ( $paged - 1 ) * $per_page ) ) ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * SQL of the combination label ("Red, XL"), taking two table placeholders (combination link, attribute) first.
	 *
	 * @param string $column Column or placeholder holding the combination id.
	 */
	private function label_sql( string $column ): string {
		return '(SELECT GROUP_CONCAT(a.name ORDER BY a.id_attribute_group SEPARATOR \', \') FROM %i pac JOIN %i a ON a.id_attribute = pac.id_attribute WHERE pac.id_product_attribute = ' . $column . ')';
	}

	/**
	 * Full table names.
	 *
	 * @return array<string,string>
	 */
	private function tables(): array {
		$names = array( 'product', 'product_attribute', 'product_attribute_combination', 'attribute', 'stock', 'stock_mvt', 'stock_mvt_reason', 'warehouse' );

		return array_combine( $names, array_map( fn( string $n ): string => $this->db->prefix . 'bs_store_' . $n, $names ) );
	}
}
