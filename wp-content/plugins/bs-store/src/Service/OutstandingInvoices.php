<?php
/**
 * Invoices of business customers that are not fully paid yet (thirty bees' Outstanding page).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * An invoice is paid by the payments linked to it in order_invoice_payment. The money rules are pure static methods.
 */
final class OutstandingInvoices {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * One page of invoices with something left to pay, newest first.
	 *
	 * @param int $per_page Rows per page.
	 * @param int $paged    Page, from 1.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function page( int $per_page, int $paged ): array {
		$p    = $this->db->prefix . 'bs_store_';
		$from = 'FROM %i i JOIN %i o ON o.id_order = i.id_order LEFT JOIN %i c ON c.id_customer = o.id_customer LEFT JOIN (SELECT ip.id_order_invoice, SUM(op.amount) AS paid FROM %i ip JOIN %i op ON op.id_order_payment = ip.id_order_payment GROUP BY ip.id_order_invoice) pay ON pay.id_order_invoice = i.id_order_invoice WHERE i.number > 0 AND i.total_paid_tax_incl - COALESCE(pay.paid, 0) > 0.000001';
		$args = array( $p . 'order_invoice', $p . 'orders', $p . 'customer', $p . 'order_invoice_payment', $p . 'order_payment' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables; $from holds only placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from}", ...$args ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables; $from holds only placeholders and fixed text.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT i.id_order_invoice, i.number, i.date_add, i.id_order, i.total_paid_tax_incl AS total, COALESCE(pay.paid, 0) AS paid, o.id_customer, o.id_currency, c.firstname, c.lastname, c.company, c.outstanding_allow_amount {$from} ORDER BY i.date_add DESC LIMIT %d OFFSET %d", ...array_merge( $args, array( $per_page, ( max( 1, $paged ) - 1 ) * $per_page ) ) ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * What every listed customer owes over all their invoices, in the default currency.
	 *
	 * @param int[] $customer_ids Customers.
	 * @param int   $precision    Decimals.
	 * @return array<int,float> id_customer => owed.
	 */
	public function owed_by( array $customer_ids, int $precision ): array {
		$customer_ids = array_values( array_filter( array_map( 'intval', $customer_ids ) ) );
		if ( array() === $customer_ids ) {
			return array();
		}
		$p   = $this->db->prefix . 'bs_store_';
		$in  = implode( ', ', array_fill( 0, count( $customer_ids ), '%d' ) );
		$sql = "SELECT o.id_customer, o.conversion_rate, i.total_paid_tax_incl AS total, COALESCE((SELECT SUM(op.amount) FROM %i ip JOIN %i op ON op.id_order_payment = ip.id_order_payment WHERE ip.id_order_invoice = i.id_order_invoice), 0) AS paid FROM %i i JOIN %i o ON o.id_order = i.id_order WHERE i.number > 0 AND o.id_customer IN ({$in})";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $sql holds only placeholders and fixed text.
		$rows = $this->db->get_results( $this->db->prepare( $sql, $p . 'order_invoice_payment', $p . 'order_payment', $p . 'order_invoice', $p . 'orders', ...$customer_ids ), ARRAY_A );

		return self::by_customer( is_array( $rows ) ? $rows : array(), $precision );
	}

	/**
	 * What is left to pay on one invoice.
	 *
	 * @param float $total     Invoice total with tax.
	 * @param float $paid      Payments linked to it.
	 * @param int   $precision Decimals.
	 */
	public static function owed( float $total, float $paid, int $precision ): float {
		return max( 0.0, round( $total - $paid, $precision ) );
	}

	/**
	 * Owed amounts summed per customer, in the default currency.
	 *
	 * @param array<int,array{id_customer:int|string,total:float|string,paid:float|string,conversion_rate?:float|string}> $rows Invoices.
	 * @param int                                                                         $precision Decimals.
	 * @return array<int,float>
	 */
	public static function by_customer( array $rows, int $precision ): array {
		$sums = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['id_customer'];
			// Invoices in other currencies are added in the default currency, at the order's rate.
			$owed        = Money::convert( self::owed( (float) $row['total'], (float) $row['paid'], $precision ), (float) ( $row['conversion_rate'] ?? 1.0 ), 1.0 );
			$sums[ $id ] = round( ( $sums[ $id ] ?? 0.0 ) + $owed, $precision );
		}

		return $sums;
	}

	/**
	 * Whether a customer owes more than they are allowed to.
	 *
	 * @param float $owed    Owed over all invoices.
	 * @param float $allowed outstanding_allow_amount.
	 */
	public static function over_limit( float $owed, float $allowed ): bool {
		return $owed > $allowed;
	}
}
