<?php
/**
 * Uninstall: drops the booking tables and deletes the plugin's options and settings. The store's own rows stay (the
 * booked times written on order lines and cart personalisations remain as text).
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$bs_store_booking_autoload = dirname( __DIR__ ) . '/bs-store/autoload.php';
if ( is_readable( $bs_store_booking_autoload ) ) {
	require_once $bs_store_booking_autoload;
	( new BlazingSun\Store\Database\Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the store's settings table; removes only this plugin's settings.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name LIKE %s', $wpdb->prefix . 'bs_store_configuration', $wpdb->esc_like( 'BS_BOOKING_' ) . '%' ) );
} else {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- tables left behind must leave a trace.
	error_log( '[bs-store-booking] BS Store is gone; the bs_store_booking* tables were not dropped.' );
}
delete_option( 'bs_store_booking_enabled' );
delete_option( 'bs_store_booking_seeds' );
delete_option( 'bs_store_booking_db_version' );
wp_clear_scheduled_hook( 'bs_store_booking_tidy' );
