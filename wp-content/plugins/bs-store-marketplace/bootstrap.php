<?php
/**
 * Plugin bootstrap: loads the classes, keeps the tables up to date and starts the controllers once BS Store runs.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Database\Migrator;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\StoreMarketplace\Controller\AddonController;
use BlazingSun\StoreMarketplace\Controller\ExtensionController;
use BlazingSun\StoreMarketplace\Controller\MarketplaceApiController;
use BlazingSun\StoreMarketplace\Controller\OrderController;
use BlazingSun\StoreMarketplace\Controller\SellerFormsController;
use BlazingSun\StoreMarketplace\Controller\SellerPagesController;
use BlazingSun\StoreMarketplace\Exchange\ExchangeApiController;
use BlazingSun\StoreMarketplace\Exchange\ExchangeController;
use BlazingSun\StoreMarketplace\Exchange\Exchanges;
use BlazingSun\StoreMarketplace\Marketplace;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

/** Raise when a file in data/ is added or changed: the tables are then updated on the next wp-admin request. */
const BS_STORE_MARKETPLACE_DB_VERSION = '2';

/** Main plugin file. */
const BS_STORE_MARKETPLACE_FILE = __DIR__ . '/bs-store-marketplace.php';

/**
 * Creates or updates the marketplace tables (with BS Store's migrator) and runs the seed files that have not run yet.
 */
function bs_store_marketplace_migrate(): void {
	global $wpdb;
	if ( ! class_exists( Migrator::class ) ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- BS Store missing must leave a trace.
		error_log( '[bs-store-marketplace] BS Store is not active; the marketplace tables were not created.' );
		return;
	}
	$applied = ( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate( (array) get_option( 'bs_store_marketplace_seeds', array() ) );
	update_option( 'bs_store_marketplace_seeds', $applied, false );
	update_option( 'bs_store_marketplace_db_version', BS_STORE_MARKETPLACE_DB_VERSION, false );
}

register_activation_hook( BS_STORE_MARKETPLACE_FILE, 'bs_store_marketplace_migrate' );

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( AdminController::class ) ) {
			return;
		}
		if ( is_admin() && BS_STORE_MARKETPLACE_DB_VERSION !== get_option( 'bs_store_marketplace_db_version' ) ) {
			bs_store_marketplace_migrate();
		}
		if ( BS_STORE_MARKETPLACE_DB_VERSION !== get_option( 'bs_store_marketplace_db_version' ) ) {
			return;
		}
		if ( is_admin() ) {
			( new AddonController( BS_STORE_MARKETPLACE_FILE ) )->register();
		}
		if ( ! AddonController::active() ) {
			return;
		}
		// BS Store hands over its services once it runs (its own plugins_loaded callback, priority 10).
		add_action(
			'bs_store_loaded',
			static function ( array $services ): void {
				global $wpdb;
				$config = $services['config'];
				$shop   = $services['shop'];
				if ( ! $config instanceof Configuration || ! $shop instanceof ShopContext || ! $services['cart_api'] instanceof CartController ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a changed store must leave a trace.
					error_log( '[bs-store-marketplace] BS Store handed over unexpected services; the marketplace is not started.' );
					return;
				}
				$market    = Marketplace::boot( $wpdb, $config, $shop );
				$presenter = new ProductPresenter( new PriceService( $wpdb, $config, $shop->shop_id() ), new StockService( $wpdb, $config, $shop ), new ProductRepository( $wpdb ), StoreLinks::current(), $config );
				( new ExtensionController( $market->catalog ) )->register();
				( new OrderController( $market->orders ) )->register();
				( new SellerPagesController( $market, $presenter, BS_STORE_MARKETPLACE_FILE ) )->register();
				( new SellerFormsController( $market ) )->register();
				$market_api = new MarketplaceApiController( $market, $services['cart_api'], $presenter );
				$market_api->register();
				if ( $services['orders'] instanceof Closure ) {
					$exchanges = Exchanges::boot( $wpdb, $config, $shop, $services['orders'], $market->mailer );
					$exchange  = new ExchangeController( $exchanges, $config );
					$exchange->register();
					( new ExchangeApiController( $exchanges, $market_api, $exchange ) )->register();
				}
			}
		);
	},
	5
);
