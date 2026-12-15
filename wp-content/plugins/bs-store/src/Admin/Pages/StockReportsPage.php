<?php
/**
 * The read-only stock screens: Stock Movement, Instant Stock Status and Stock Coverage. One class, the page slug picks the report.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Sections\Stock;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\StockMvtReason;
use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Money;
use BlazingSun\Store\Service\OrderStock;
use BlazingSun\Store\Service\StockManager;
use BlazingSun\Store\Service\StockReports;

/**
 * Stock reports page.
 */
final class StockReportsPage implements CustomScreenInterface {

	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Nothing to handle: the reports only read.
	 */
	public function register(): void {}

	/**
	 * Prints the report of the current page.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters of a read-only list.
		$slug      = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$paged     = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$warehouse = isset( $_GET['id_warehouse'] ) ? absint( wp_unslash( $_GET['id_warehouse'] ) ) : -1;
		$reason    = isset( $_GET['id_reason'] ) ? absint( wp_unslash( $_GET['id_reason'] ) ) : 0;
		$days      = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 0;
		// phpcs:enable
		$titles = array(
			Stock::ADVANCED_SLUGS[2] => __( 'Stock Movement', 'bs-store' ),
			Stock::ADVANCED_SLUGS[3] => __( 'Instant Stock Status', 'bs-store' ),
			Stock::ADVANCED_SLUGS[4] => __( 'Stock Coverage', 'bs-store' ),
		);
		if ( ! isset( $titles[ $slug ] ) || StockManagementPage::off_notice( $this->config, $this->plugin_file, $titles[ $slug ] ) ) {
			return;
		}
		$warehouses = Warehouse::options( 'name' );
		// Movements default to every warehouse; the other reports to the first one, so values share one currency.
		if ( $warehouse < 0 ) {
			$warehouse = Stock::ADVANCED_SLUGS[2] === $slug ? 0 : (int) array_key_first( $warehouses );
		}
		global $wpdb;
		$reports = new StockReports( $wpdb );
		$report  = match ( $slug ) {
			Stock::ADVANCED_SLUGS[2] => $this->movements( $reports->movements( $warehouse, $reason, $paged, self::PER_PAGE ) ),
			Stock::ADVANCED_SLUGS[3] => $this->status( $reports->status( $warehouse, $paged, self::PER_PAGE ), $warehouse ),
			default                  => $this->coverage( $reports->status( $warehouse, $paged, self::PER_PAGE ), $warehouse, $days > 0 ? $days : (int) $this->config->get( 'BS_STOCK_COVER_DAYS', '7' ) ),
		};

		$bs_store = $report + array(
			'title'      => $titles[ $slug ],
			'slug'       => $slug,
			'paged'      => $paged,
			'warehouse'  => $warehouse,
			'warehouses' => $warehouses,
			'reason'     => $reason,
			'reasons'    => Stock::ADVANCED_SLUGS[2] === $slug ? StockMvtReason::options( 'name' ) : null,
			'days'       => Stock::ADVANCED_SLUGS[4] === $slug ? ( $days > 0 ? $days : (int) $this->config->get( 'BS_STOCK_COVER_DAYS', '7' ) ) : null,
		);
		require dirname( $this->plugin_file ) . '/templates/admin/stock-report.php';
	}

	/**
	 * Movement rows for the table.
	 *
	 * @param array{rows:array<int,array<string,string>>,total:int} $page Movements.
	 * @return array<string,mixed>
	 */
	private function movements( array $page ): array {
		$rows = array();
		foreach ( $page['rows'] as $row ) {
			$user   = (int) $row['id_employee'] > 0 ? get_userdata( (int) $row['id_employee'] ) : false;
			$rows[] = array(
				$row['date_add'],
				self::product_label( $row ),
				(string) $row['warehouse'],
				( 1 === (int) $row['sign'] ? '+' : '−' ) . $row['physical_quantity'],
				number_format_i18n( (float) $row['price_te'], 2 ),
				(string) $row['reason'],
				false !== $user ? $user->display_name : '—',
			);
		}

		return array(
			'intro'   => __( 'Every change of stock in the warehouses, newest first.', 'bs-store' ),
			'columns' => array( __( 'Date', 'bs-store' ), __( 'Product', 'bs-store' ), __( 'Warehouse', 'bs-store' ), __( 'Quantity', 'bs-store' ), __( 'Unit price (tax excl.)', 'bs-store' ), __( 'Reason', 'bs-store' ), __( 'By', 'bs-store' ) ),
			'rows'    => $rows,
			'total'   => $page['total'],
			'pages'   => (int) ceil( $page['total'] / self::PER_PAGE ),
		);
	}

	/**
	 * Instant stock status rows: physical, usable, real quantity and value.
	 *
	 * @param array{rows:array<int,array<string,string>>,total:int} $page         Stock per product.
	 * @param int                                                   $id_warehouse Warehouse.
	 * @return array<string,mixed>
	 */
	private function status( array $page, int $id_warehouse ): array {
		global $wpdb;
		$manager  = new StockManager( $wpdb, $this->config, array( new OrderStock( $wpdb ), 'client_orders' ) );
		$currency = $this->currency( $id_warehouse );
		$rows     = array();
		foreach ( $page['rows'] as $row ) {
			$rows[] = array(
				self::product_label( $row ),
				(string) $row['reference'],
				(string) $row['physical'],
				(string) $row['usable'],
				(string) $manager->real_quantity( (int) $row['id_product'], (int) $row['id_product_attribute'], array( $id_warehouse ), true ),
				null === $currency ? number_format_i18n( (float) $row['valuation'], 2 ) : Money::format( (float) $row['valuation'], $currency ),
			);
		}

		return array(
			'intro'   => __( 'Stock in the warehouse now. Real quantity: what can be sold minus customer orders not shipped yet, plus supply orders on the way. Value: physical quantity at purchase price, tax excluded.', 'bs-store' ),
			'columns' => array( __( 'Product', 'bs-store' ), __( 'Reference', 'bs-store' ), __( 'Physical', 'bs-store' ), __( 'Usable', 'bs-store' ), __( 'Real quantity', 'bs-store' ), __( 'Value', 'bs-store' ) ),
			'rows'    => $rows,
			'total'   => $page['total'],
			'pages'   => (int) ceil( $page['total'] / self::PER_PAGE ),
		);
	}

	/**
	 * Coverage rows: how many days the stock lasts at the pace of past sales.
	 *
	 * @param array{rows:array<int,array<string,string>>,total:int} $page         Stock per product.
	 * @param int                                                   $id_warehouse Warehouse.
	 * @param int                                                   $days         Period of past sales in days.
	 * @return array<string,mixed>
	 */
	private function coverage( array $page, int $id_warehouse, int $days ): array {
		// Called as $sales( product, combination, days, warehouse ): quantity sold.
		global $wpdb;
		$sales = array( new OrderStock( $wpdb ), 'sales' );
		$rows  = array();
		foreach ( $page['rows'] as $row ) {
			$sold   = $sales( (int) $row['id_product'], (int) $row['id_product_attribute'], $days, $id_warehouse );
			$left   = StockManager::days_left( (int) $row['usable'], $sold, $days );
			$rows[] = array(
				self::product_label( $row ),
				(string) $row['reference'],
				(string) $row['usable'],
				(string) $sold,
				$left < 0 ? __( 'Unknown', 'bs-store' ) : (string) $left,
			);
		}

		return array(
			'intro'   => __( 'Days of stock left at the pace of the sales of the chosen period. Sales are counted from customer orders, which the store does not take yet, so every product shows "Unknown" until then.', 'bs-store' ),
			'columns' => array( __( 'Product', 'bs-store' ), __( 'Reference', 'bs-store' ), __( 'Usable', 'bs-store' ), __( 'Sold in the period', 'bs-store' ), __( 'Days left', 'bs-store' ) ),
			'rows'    => $rows,
			'total'   => $page['total'],
			'pages'   => (int) ceil( $page['total'] / self::PER_PAGE ),
		);
	}

	/**
	 * Currency of a warehouse as the columns Money::format() reads; null when unknown.
	 *
	 * @param int $id_warehouse Warehouse.
	 * @return array<string,mixed>|null
	 */
	private function currency( int $id_warehouse ): ?array {
		$warehouse = $id_warehouse > 0 ? Warehouse::find( $id_warehouse ) : null;
		$currency  = null === $warehouse ? null : Currency::find( (int) $warehouse->get( 'id_currency' ) );
		if ( null === $currency ) {
			return null;
		}
		$columns = array();
		foreach ( array_keys( Currency::definition()['fields'] ) as $field ) {
			$columns[ $field ] = $currency->get( $field );
		}

		return $columns;
	}

	/**
	 * "Product — Red, XL".
	 *
	 * @param array<string,mixed> $row Row with product and combination.
	 */
	private static function product_label( array $row ): string {
		$combination = (string) ( $row['combination'] ?? '' );

		return (string) ( $row['product'] ?? '' ) . ( '' !== $combination ? ' — ' . $combination : '' );
	}
}
