<?php
/**
 * Plugin bootstrap: loads the classes, keeps the tables up to date and starts the controllers once BS Store runs.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Database\Migrator;
use BlazingSun\StoreRecovery\Controller\AddonController;
use BlazingSun\StoreRecovery\Controller\ExtensionController;
use BlazingSun\StoreRecovery\Controller\LinkController;
use BlazingSun\StoreRecovery\Controller\TrackingController;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

/** Raise when a file in data/ is added or changed: the tables are then updated on the next wp-admin request. */
const BS_STORE_RECOVERY_DB_VERSION = '1';

/** Main plugin file. */
const BS_STORE_RECOVERY_FILE = __DIR__ . '/bs-store-recovery.php';

/**
 * Creates or updates the tables (with BS Store's migrator) and runs the seed files that have not run yet.
 */
function bs_store_recovery_migrate(): void {
	global $wpdb;
	if ( ! class_exists( Migrator::class ) ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- BS Store missing must leave a trace.
		error_log( '[bs-store-recovery] BS Store is not active; the abandoned-cart tables were not created.' );
		return;
	}
	$applied = ( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate( (array) get_option( 'bs_store_recovery_seeds', array() ) );
	update_option( 'bs_store_recovery_seeds', $applied, false );
	update_option( 'bs_store_recovery_db_version', BS_STORE_RECOVERY_DB_VERSION, false );
}

register_activation_hook( BS_STORE_RECOVERY_FILE, 'bs_store_recovery_migrate' );
register_deactivation_hook(
	BS_STORE_RECOVERY_FILE,
	static function (): void {
		wp_clear_scheduled_hook( ExtensionController::CRON );
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( AdminController::class ) ) {
			return;
		}
		if ( is_admin() && BS_STORE_RECOVERY_DB_VERSION !== get_option( 'bs_store_recovery_db_version' ) ) {
			bs_store_recovery_migrate();
		}
		if ( BS_STORE_RECOVERY_DB_VERSION !== get_option( 'bs_store_recovery_db_version' ) ) {
			return;
		}
		if ( is_admin() ) {
			( new AddonController( BS_STORE_RECOVERY_FILE ) )->register();
		}
		if ( ! AddonController::active() ) {
			return;
		}
		// BS Store hands over its services once it runs (its own plugins_loaded callback, priority 10).
		add_action(
			'bs_store_loaded',
			static function ( array $services ): void {
				global $wpdb;
				( new ExtensionController( $wpdb, $services['config'], $services['shop']->shop_id() ) )->register();
				( new TrackingController( $wpdb, $services['config'], $services['cart_api'], BS_STORE_RECOVERY_FILE ) )->register();
				( new LinkController( $wpdb, $services['cart_api'] ) )->register();
			}
		);
	},
	5
);
