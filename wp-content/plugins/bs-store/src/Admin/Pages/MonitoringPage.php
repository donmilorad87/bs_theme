<?php
/**
 * Catalog → Monitoring: the categories and products that need attention, each list paged.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Service\CatalogMonitor;
use BlazingSun\Store\Service\Configuration;

/**
 * Read-only page; nothing to handle.
 */
final class MonitoringPage implements CustomScreenInterface {

	private const PER_PAGE = 20;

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
	 * No handlers.
	 */
	public function register(): void {}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		global $wpdb;
		$monitor = new CatalogMonitor( $wpdb );
		$lists   = array();
		foreach ( CatalogMonitor::lists() as $key => $title ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paging only.
			$paged         = isset( $_GET[ 'paged_' . $key ] ) ? max( 1, absint( wp_unslash( $_GET[ 'paged_' . $key ] ) ) ) : 1;
			$page          = $monitor->page( $key, $paged, self::PER_PAGE );
			$lists[ $key ] = array(
				'title' => $title,
				'paged' => $paged,
				'pages' => (int) ceil( $page['total'] / self::PER_PAGE ),
			) + $page;
		}
		$bs_store = array(
			'lists' => $lists,
			'limit' => CatalogMonitor::COUNT_LIMIT,
		);
		require dirname( $this->plugin_file ) . '/templates/admin/monitoring.php';
	}
}
