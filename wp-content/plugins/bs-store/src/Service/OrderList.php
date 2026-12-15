<?php
/**
 * The back-office order list: one page of orders with their customer and status, filtered and sorted.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Filters (all optional): state (id), from / to (Y-m-d, on the order date), customer (name or email part),
 * reference (part). "new_customer" is 1 when the customer has no valid order placed before this one.
 */
final class OrderList {

	/** Sort keys of the list => SQL expression. */
	private const SORTS = array(
		'id'        => 'o.id_order',
		'reference' => 'o.reference',
		'customer'  => 'customer_name',
		'total'     => 'o.total_paid_tax_incl',
		'payment'   => 'o.payment',
		'state'     => 'state_name',
		'date'      => 'o.date_add',
	);

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * One page of orders.
	 *
	 * @param array<string,int|string> $filters  Filters.
	 * @param string                   $orderby  Sort key.
	 * @param string                   $order    asc | desc.
	 * @param int                      $page     Page, from 1.
	 * @param int                      $per_page Rows per page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function page( array $filters, string $orderby, string $order, int $page, int $per_page ): array {
		$p     = $this->db->prefix . 'bs_store_';
		$where = self::conditions( $filters );
		$from  = 'FROM %i o LEFT JOIN %i c ON c.id_customer = o.id_customer LEFT JOIN %i s ON s.id_order_state = o.current_state WHERE ' . $where['sql'];
		$sort  = self::order_by( $orderby, $order );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $from holds only placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from}", $p . 'orders', $p . 'customer', $p . 'order_state', ...$where['params'] ) );
		$sql   = "SELECT o.id_order, o.reference, o.id_customer, o.id_currency, o.total_paid_tax_incl, o.payment, o.current_state, o.date_add, CONCAT(c.firstname, ' ', c.lastname) AS customer_name, c.firstname, c.lastname, c.email, s.name AS state_name, s.color AS state_color, NOT EXISTS (SELECT 1 FROM %i p WHERE p.id_customer = o.id_customer AND p.valid = 1 AND p.id_order < o.id_order) AS new_customer {$from} ORDER BY {$sort} LIMIT %d OFFSET %d";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $sql holds only placeholders, fixed text and a whitelisted sort.
		$rows = $this->db->get_results( $this->db->prepare( $sql, $p . 'orders', $p . 'orders', $p . 'customer', $p . 'order_state', ...array_merge( $where['params'], array( max( 1, $per_page ), ( max( 1, $page ) - 1 ) * max( 1, $per_page ) ) ) ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * WHERE part (aliases o = order, c = customer) and its values.
	 *
	 * @param array<string,int|string> $filters Filters.
	 * @return array{sql:string,params:array<int,int|string>}
	 */
	public static function conditions( array $filters ): array {
		$sql    = array( '1 = 1' );
		$params = array();
		if ( (int) ( $filters['state'] ?? 0 ) > 0 ) {
			$sql[]    = 'o.current_state = %d';
			$params[] = (int) $filters['state'];
		}
		foreach ( array(
			'from' => array( '>=', ' 00:00:00' ),
			'to'   => array( '<=', ' 23:59:59' ),
		) as $key => $rule ) {
			$date = (string) ( $filters[ $key ] ?? '' );
			if ( self::is_day( $date ) ) {
				$sql[]    = 'o.date_add ' . $rule[0] . ' %s';
				$params[] = $date . $rule[1];
			}
		}
		$customer = trim( (string) ( $filters['customer'] ?? '' ) );
		if ( '' !== $customer ) {
			$sql[]  = '(c.email LIKE %s OR CONCAT(c.firstname, \' \', c.lastname) LIKE %s)';
			$params = array_merge( $params, array_fill( 0, 2, '%' . addcslashes( $customer, '_%\\' ) . '%' ) );
		}
		$reference = trim( (string) ( $filters['reference'] ?? '' ) );
		if ( '' !== $reference ) {
			$sql[]    = 'o.reference LIKE %s';
			$params[] = '%' . addcslashes( $reference, '_%\\' ) . '%';
		}

		return array(
			'sql'    => implode( ' AND ', $sql ),
			'params' => $params,
		);
	}

	/**
	 * ORDER BY part from a sort key; unknown keys sort by newest order first.
	 *
	 * @param string $orderby Sort key.
	 * @param string $order   asc | desc.
	 */
	public static function order_by( string $orderby, string $order ): string {
		if ( ! isset( self::SORTS[ $orderby ] ) ) {
			return 'o.id_order DESC';
		}

		return self::SORTS[ $orderby ] . ( 'asc' === strtolower( $order ) ? ' ASC' : ' DESC' );
	}

	/**
	 * Whether a value is a real Y-m-d day.
	 *
	 * @param string $date Value.
	 */
	public static function is_day( string $date ): bool {
		$parts = explode( '-', $date );

		return 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] );
	}
}
