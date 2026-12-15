<?php
/**
 * Key figures shown above the orders, products and customers lists (thirty bees' KPI bar), as tiles for Ui\Kpi::row().
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Each list asks for its tiles once per page view: a handful of COUNT / SUM queries on indexed columns.
 */
final class AdminKpis {

	/**
	 * Constructor.
	 *
	 * @param wpdb   $db          WordPress database object.
	 * @param string $now         Current time, Y-m-d H:i:s in the site's timezone.
	 * @param int    $id_currency Default currency (sums are converted to it).
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly string $now,
		private readonly int $id_currency
	) {}

	/**
	 * Built for the running site (screen definitions call this inside their kpis closure).
	 */
	public static function for_site(): self {
		global $wpdb;

		return new self( $wpdb, current_time( 'mysql' ), (int) ( new Configuration( $wpdb ) )->get( 'BS_CURRENCY_DEFAULT', '1' ) );
	}

	/**
	 * Orders list: orders, sales, average order value (30 days) and carts left yesterday.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function orders(): array {
		$since = $this->days_ago( 30 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; figures for one page view.
		$sales     = $this->db->get_row(
			$this->db->prepare(
				'SELECT COUNT(*) AS orders, COALESCE(SUM(total_paid_tax_excl / IF(conversion_rate > 0, conversion_rate, 1)), 0) AS total FROM %i WHERE valid = 1 AND date_add >= %s',
				$this->table( 'orders' ),
				$since
			),
			ARRAY_A
		);
		$abandoned = (int) $this->db->get_var(
			$this->db->prepare(
				'SELECT COUNT(*) FROM %i c LEFT JOIN %i o ON o.id_cart = c.id_cart WHERE o.id_order IS NULL AND c.date_upd BETWEEN %s AND %s',
				$this->table( 'cart' ),
				$this->table( 'orders' ),
				$this->days_ago( 2 ),
				$this->days_ago( 1 )
			)
		);
		// phpcs:enable
		$count = (int) ( $sales['orders'] ?? 0 );
		$total = (float) ( $sales['total'] ?? 0 );

		return array(
			$this->tile( __( 'Orders', 'bs-store' ), (string) $count, __( '30 days', 'bs-store' ), 'cart', 'blue' ),
			$this->tile( __( 'Sales', 'bs-store' ), OrderPresenter::money( $total, $this->id_currency ), __( '30 days, tax excl.', 'bs-store' ), 'money-alt', 'green' ),
			$this->tile( __( 'Average order value', 'bs-store' ), OrderPresenter::money( self::average( $total, $count ), $this->id_currency ), __( '30 days, tax excl.', 'bs-store' ), 'chart-bar', 'violet' ),
			$this->tile( __( 'Abandoned carts', 'bs-store' ), (string) $abandoned, __( 'Left yesterday, no order', 'bs-store' ), 'warning', 'red' ),
		);
	}

	/**
	 * Products list: out of stock, average gross margin, disabled, number of products.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function products(): array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; figures for one page view.
		$row = $this->db->get_row(
			$this->db->prepare(
				'SELECT COUNT(*) AS products, SUM(p.active = 0) AS disabled, SUM(p.active = 1 AND COALESCE(s.quantity, 0) <= 0) AS out_of_stock, SUM(p.active = 1) AS enabled,
					AVG(CASE WHEN p.active = 1 AND p.price > 0 AND p.wholesale_price > 0 THEN (p.price - p.wholesale_price) / p.price END) AS margin
				FROM %i p LEFT JOIN %i s ON s.id_product = p.id_product AND s.id_product_attribute = 0',
				$this->table( 'product' ),
				$this->table( 'stock_available' )
			),
			ARRAY_A
		);
		// phpcs:enable
		$products = (int) ( $row['products'] ?? 0 );
		$margin   = null === ( $row['margin'] ?? null ) ? '—' : self::percent( (int) round( (float) $row['margin'] * 1000 ), 1000 );

		return array(
			$this->tile( __( 'Out of stock', 'bs-store' ), self::percent( (int) ( $row['out_of_stock'] ?? 0 ), (int) ( $row['enabled'] ?? 0 ) ), __( 'Of the enabled products', 'bs-store' ), 'archive', 'blue' ),
			$this->tile( __( 'Average gross margin', 'bs-store' ), $margin, __( 'Price against cost price', 'bs-store' ), 'tag', 'red' ),
			$this->tile( __( 'Disabled products', 'bs-store' ), self::percent( (int) ( $row['disabled'] ?? 0 ), $products ), __( 'Of all products', 'bs-store' ), 'hidden', 'violet' ),
			$this->tile( __( 'Products', 'bs-store' ), (string) $products, __( 'All time', 'bs-store' ), 'products', 'green' ),
		);
	}

	/**
	 * Customers list: customers, orders per customer, newsletter, new in 30 days.
	 *
	 * @return array<int,array<string,string>>
	 */
	public function customers(): array {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; figures for one page view.
		$row    = $this->db->get_row(
			$this->db->prepare(
				'SELECT COUNT(*) AS customers, SUM(newsletter = 1) AS newsletter, SUM(date_add >= %s) AS recent FROM %i WHERE deleted = 0',
				$this->days_ago( 30 ),
				$this->table( 'customer' )
			),
			ARRAY_A
		);
		$orders = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE valid = 1', $this->table( 'orders' ) ) );
		// phpcs:enable
		$customers = (int) ( $row['customers'] ?? 0 );

		return array(
			$this->tile( __( 'Customers', 'bs-store' ), (string) $customers, __( 'All time', 'bs-store' ), 'groups', 'blue' ),
			$this->tile( __( 'Orders per customer', 'bs-store' ), self::ratio( $orders, $customers ), __( 'All time', 'bs-store' ), 'cart', 'violet' ),
			$this->tile( __( 'Newsletter registrations', 'bs-store' ), (string) (int) ( $row['newsletter'] ?? 0 ), __( 'All time', 'bs-store' ), 'email', 'green' ),
			$this->tile( __( 'New customers', 'bs-store' ), (string) (int) ( $row['recent'] ?? 0 ), __( '30 days', 'bs-store' ), 'admin-users', 'red' ),
		);
	}

	/**
	 * Share as "37.5 %" (one decimal, none when whole); "0 %" when there is nothing to count.
	 *
	 * @param int $part  Counted rows.
	 * @param int $whole All rows.
	 */
	public static function percent( int $part, int $whole ): string {
		return ( $whole > 0 ? (string) round( 100 * $part / $whole, 1 ) : '0' ) . ' %';
	}

	/**
	 * Average, 0 for no items.
	 *
	 * @param float $total Sum.
	 * @param int   $count Number of items.
	 */
	public static function average( float $total, int $count ): float {
		return $count > 0 ? $total / $count : 0.0;
	}

	/**
	 * Ratio with up to two decimals, "0" when the divisor is 0.
	 *
	 * @param int $part  Dividend.
	 * @param int $whole Divisor.
	 */
	public static function ratio( int $part, int $whole ): string {
		return $whole > 0 ? (string) round( $part / $whole, 2 ) : '0';
	}

	/**
	 * One tile.
	 *
	 * @param string $label Title.
	 * @param string $value Value.
	 * @param string $sub   Period.
	 * @param string $icon  Dashicon name.
	 * @param string $tone  blue | red | violet | green.
	 * @return array<string,string>
	 */
	private function tile( string $label, string $value, string $sub, string $icon, string $tone ): array {
		return array(
			'label' => $label,
			'value' => $value,
			'sub'   => $sub,
			'icon'  => $icon,
			'tone'  => $tone,
		);
	}

	/**
	 * Time N days before now.
	 *
	 * @param int $days Days.
	 */
	private function days_ago( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( $this->now ) - $days * DAY_IN_SECONDS );
	}

	/**
	 * Prefixed table name.
	 *
	 * @param string $name Table without prefix.
	 */
	private function table( string $name ): string {
		return $this->db->prefix . 'bs_store_' . $name;
	}
}
