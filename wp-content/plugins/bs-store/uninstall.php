<?php
/**
 * Uninstall: drops the store tables and deletes the plugin's options.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

use BlazingSun\Store\Database\Migrator;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

global $wpdb;

( new Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
delete_option( 'bs_store_enabled' );
delete_option( 'bs_store_seeds' );
delete_option( 'bs_store_db_version' );
delete_option( 'bs_store_paypal_token' );
delete_option( 'bs_store_geolocation_public_ip' );
wp_clear_scheduled_hook( 'bs_store_geolocation_refresh' );
foreach ( get_users(
	array(
		'fields'     => 'ID',
		'capability' => 'manage_options',
	)
) as $bs_store_user_id ) {
	delete_option( 'bs_store_form_' . $bs_store_user_id );
	delete_option( 'bs_store_ws_key_' . $bs_store_user_id );
	delete_option( 'bs_store_csv_import_' . $bs_store_user_id );
	delete_option( 'bs_store_shop_import_' . $bs_store_user_id );
	delete_option( 'bs_store_flash_' . $bs_store_user_id );
}

// Uploaded import files.
$bs_store_private_dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'bs-store-private';
if ( is_dir( $bs_store_private_dir ) && WP_Filesystem() ) {
	global $wp_filesystem;
	$wp_filesystem->delete( $bs_store_private_dir, true );
}
