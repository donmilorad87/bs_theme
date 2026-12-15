<?php
/**
 * Uninstall: drops the marketplace tables (exchanges included) and deletes the plugin's options, settings and the
 * exchange expiry cron. Sellers' store products, their images, the hidden "Exchange surcharge" product and the store
 * orders stay (they are the store's own rows).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$bs_store_marketplace_autoload = dirname( __DIR__ ) . '/bs-store/autoload.php';
if ( is_readable( $bs_store_marketplace_autoload ) ) {
	require_once $bs_store_marketplace_autoload;
	( new BlazingSun\Store\Database\Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the store's settings table; removes only this plugin's settings.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE name LIKE %s', $wpdb->prefix . 'bs_store_configuration', $wpdb->esc_like( 'BS_MP_' ) . '%' ) );
} else {
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- tables left behind must leave a trace.
	error_log( '[bs-store-marketplace] BS Store is gone; the bs_store_mp_* tables were not dropped.' );
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- forms sent back with errors, one option per user.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'bs_store_mp_form_' ) . '%' ) );
delete_option( 'bs_store_mp_exchange_product' );
wp_clear_scheduled_hook( 'bs_store_mp_exchange_expire' );
delete_option( 'bs_store_marketplace_enabled' );
delete_option( 'bs_store_marketplace_seeds' );
delete_option( 'bs_store_marketplace_db_version' );
