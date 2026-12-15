<?php
/**
 * Uninstall: drops the abandoned-cart tables and deletes the plugin's options, settings and message texts. Vouchers
 * already sent stay in the store (customers may still hold them).
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$bs_store_recovery_autoload = dirname( __DIR__ ) . '/bs-store/autoload.php';
if ( is_readable( $bs_store_recovery_autoload ) ) {
	require_once $bs_store_recovery_autoload;
	( new BlazingSun\Store\Database\Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the store's tables; removes only this plugin's rows.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name LIKE %s', $wpdb->prefix . 'bs_store_configuration', $wpdb->esc_like( 'BS_RECOVERY_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE template LIKE %s', $wpdb->prefix . 'bs_store_notification_template', $wpdb->esc_like( 'recovery_' ) . '%' ) );
	// phpcs:enable
} else {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- tables left behind must leave a trace.
	error_log( '[bs-store-recovery] BS Store is gone; the bs_store_recovery* tables were not dropped.' );
}
foreach ( array( 'bs_store_recovery_enabled', 'bs_store_recovery_seeds', 'bs_store_recovery_db_version', 'bs_store_recovery_last_run', 'bs_store_recovery_lock' ) as $bs_store_recovery_option ) {
	delete_option( $bs_store_recovery_option );
}
wp_clear_scheduled_hook( 'bs_store_recovery_run' );
