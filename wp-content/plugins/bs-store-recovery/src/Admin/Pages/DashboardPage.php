<?php
/**
 * Abandoned carts → Dashboard: abandoned value, recovered revenue and rate, reminders, revenue by channel.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreRecovery\Controller\ExtensionController;
use BlazingSun\StoreRecovery\Service\Repository;

/**
 * Read-only.
 */
final class DashboardPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-recovery-dashboard';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file BS Store's main file.
	 */
	public function __construct( private readonly Configuration $config, string $plugin_file ) {
		unset( $plugin_file );
	}

	/**
	 * No form handlers.
	 */
	public function register(): void {}

	/**
	 * Prints the dashboard.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chooses the period shown.
		$days  = isset( $_GET['days'] ) && '7' === sanitize_key( wp_unslash( $_GET['days'] ) ) ? 7 : 30;
		$stats = ( new Repository( $GLOBALS['wpdb'] ) )->stats( time() - $days * DAY_IN_SECONDS );
		$money = fn( float $amount ): string => ( new ExtensionController( $GLOBALS['wpdb'], $this->config ) )->format_price( $amount, 0 );
		CartsPage::styles();

		$bs_store_recovery = array(
			'days'     => $days,
			'stats'    => $stats,
			'money'    => $money,
			'rate'     => $stats['abandoned'] > 0 ? round( 100 * $stats['recovered'] / $stats['abandoned'], 1 ) : 0.0,
			'period'   => static fn( int $d ): string => admin_url( 'admin.php?page=' . self::SLUG . '&days=' . $d ),
			'carts'    => admin_url( 'admin.php?page=' . CartsPage::SLUG ),
			'channels' => admin_url( 'admin.php?page=bs-store-notify-channels' ),
			'texts'    => admin_url( 'admin.php?page=bs-store-notify-templates' ),
			'steps'    => admin_url( 'admin.php?page=bs-store-recovery-steps' ),
			'last_run' => (int) get_option( ExtensionController::LAST_RUN, 0 ),
		);
		require dirname( BS_STORE_RECOVERY_FILE ) . '/templates/admin/dashboard.php';
	}
}
