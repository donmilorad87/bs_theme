<?php
/**
 * Plugin bootstrap: loads the classes, keeps the tables up to date and starts the controllers once BS Store runs.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Database\Migrator;
use BlazingSun\StoreBooking\Controller\AddonController;
use BlazingSun\StoreBooking\Controller\BookingApiController;
use BlazingSun\StoreBooking\Controller\ExtensionController;
use BlazingSun\StoreBooking\Controller\OrderController;
use BlazingSun\StoreBooking\Controller\StorefrontBookingController;
use BlazingSun\StoreBooking\Service\BookingService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

/** Raise when a file in data/ is added or changed: the tables are then updated on the next wp-admin request. */
const BS_STORE_BOOKING_DB_VERSION = '1';

/** Main plugin file. */
const BS_STORE_BOOKING_FILE = __DIR__ . '/bs-store-booking.php';

/**
 * Creates or updates the booking tables (with BS Store's migrator) and runs the seed files that have not run yet.
 */
function bs_store_booking_migrate(): void {
	global $wpdb;
	if ( ! class_exists( Migrator::class ) ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- BS Store missing must leave a trace.
		error_log( '[bs-store-booking] BS Store is not active; the booking tables were not created.' );
		return;
	}
	$applied = ( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate( (array) get_option( 'bs_store_booking_seeds', array() ) );
	update_option( 'bs_store_booking_seeds', $applied, false );
	update_option( 'bs_store_booking_db_version', BS_STORE_BOOKING_DB_VERSION, false );
}

register_activation_hook( BS_STORE_BOOKING_FILE, 'bs_store_booking_migrate' );
register_deactivation_hook(
	BS_STORE_BOOKING_FILE,
	static function (): void {
		wp_clear_scheduled_hook( ExtensionController::CRON );
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		global $wpdb;
		if ( ! class_exists( AdminController::class ) ) {
			return;
		}
		if ( is_admin() && BS_STORE_BOOKING_DB_VERSION !== get_option( 'bs_store_booking_db_version' ) ) {
			bs_store_booking_migrate();
		}
		if ( BS_STORE_BOOKING_DB_VERSION !== get_option( 'bs_store_booking_db_version' ) ) {
			return;
		}
		if ( is_admin() ) {
			( new AddonController( BS_STORE_BOOKING_FILE ) )->register();
		}
		if ( ! AddonController::active() ) {
			return;
		}
		$bookings = BookingService::create( $wpdb, wp_timezone() );
		( new ExtensionController( $bookings ) )->register();
		// BS Store hands over its services once it runs (its own plugins_loaded callback, priority 10).
		add_action(
			'bs_store_loaded',
			static function ( array $services ) use ( $bookings ): void {
				$orders = new OrderController( $bookings, $services );
				$orders->register();
				( new BookingApiController( $bookings, $orders, $services['cart_api'] ) )->register();
				( new StorefrontBookingController( $bookings, $orders, BS_STORE_BOOKING_FILE ) )->register();
			}
		);
	},
	5
);
