<?php
/**
 * Plugin bootstrap: loads the classes, keeps the tables up to date and starts the controllers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Controller\CartRuleController;
use BlazingSun\Store\Controller\CheckoutController;
use BlazingSun\Store\Controller\CustomerController;
use BlazingSun\Store\Controller\PaymentController;
use BlazingSun\Store\Controller\StorefrontCacheController;
use BlazingSun\Store\Controller\StorefrontController;
use BlazingSun\Store\Controller\WebserviceController;
use BlazingSun\Store\Database\Migrator;
use BlazingSun\Store\Service\CartRuleService;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerService;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\Store\Service\StorePages;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

/** Raise when a file in data/ is added or changed: the tables are then updated on the next wp-admin request. */
const BS_STORE_DB_VERSION = '11';

/**
 * Creates or updates the tables and runs the seed files that have not run yet.
 */
function bs_store_migrate(): void {
	global $wpdb;
	$applied = ( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate( (array) get_option( 'bs_store_seeds', array() ) );
	update_option( 'bs_store_seeds', $applied, false );
	update_option( 'bs_store_db_version', BS_STORE_DB_VERSION, false );
}

register_activation_hook( __DIR__ . '/bs-store.php', 'bs_store_migrate' );

add_action(
	'plugins_loaded',
	static function (): void {
		global $wpdb;
		// A plugin update does not fire the activation hook, so new tables are added here.
		if ( is_admin() && BS_STORE_DB_VERSION !== get_option( 'bs_store_db_version' ) ) {
			bs_store_migrate();
		}
		if ( BS_STORE_DB_VERSION !== get_option( 'bs_store_db_version' ) ) {
			// Tables are not there yet (first request after an update came from the public site): start on the next wp-admin request.
			return;
		}

		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$path   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/';
		$shop   = ShopContext::load( $wpdb, new Configuration( $wpdb ), $host, $path );
		$config = new Configuration( $wpdb, $shop->shop_id(), $shop->shop_group_id() );

		if ( AdminController::enabled() ) {
			// Profiles change on the public site too, and REST requests are not wp-admin requests.
			( new CustomerController( new CustomerService( $config ) ) )->register();
			( new WebserviceController( $config ) )->register();
			$carts      = static fn( string $cookie, int $user_id ): CartService => new CartService(
				$wpdb,
				$config,
				$shop,
				new PriceService( $wpdb, $config, $shop->shop_id() ),
				new ProductRepository( $wpdb ),
				new StockService( $wpdb, $config, $shop ),
				$cookie,
				$user_id
			);
			$api_access = new BlazingSun\Store\Controller\Api\ApiAccess( $config, new CustomerService( $config ) );
			$api_access->register();
			$cart_api = new CartController( $carts, $api_access );
			$cart_api->register();
			$cart_rules = new CartRuleService( $wpdb, $config, $shop, $carts );
			( new CartRuleController( $cart_api, $cart_rules ) )->register();
			( new BlazingSun\Store\Controller\NotifyController( $wpdb, $config, $shop->shop_id(), $cart_api, $api_access, __DIR__ . '/bs-store.php' ) )->register();
			( new PaymentController( static fn(): OrderServices => OrderServices::build( $wpdb, $config, $shop, $cart_rules ) ) )->register();
			( new CheckoutController( $wpdb, $config, $cart_api, $cart_rules, new CustomerService( $config ), static fn(): OrderServices => OrderServices::build( $wpdb, $config, $shop, $cart_rules ) ) )->register();
			StorefrontController::create( $wpdb, $config, $shop, __DIR__ . '/bs-store.php' )->register();
			( new StorefrontCacheController() )->register();
			( new BlazingSun\Store\Controller\GeolocationController( $config ) )->register();
			( new BlazingSun\Store\Controller\ImageController( $config ) )->register();
			/**
			 * The store is running: store extensions (BS Booking) take the request's services from here.
			 *
			 * @param array{config:Configuration,shop:ShopContext,cart_api:CartController,orders:callable():OrderServices} $services Services.
			 */
			do_action(
				'bs_store_loaded',
				array(
					'config'   => $config,
					'shop'     => $shop,
					'cart_api' => $cart_api,
					'orders'   => static fn(): OrderServices => OrderServices::build( $wpdb, $config, $shop, $cart_rules ),
				)
			);
			// Store API for headless clients (docs/API.md); each registers nothing while BS_API_HEADLESS is off.
			$api_services = new BlazingSun\Store\Controller\Api\ApiServices( $wpdb, $config, $cart_api, $cart_rules, static fn(): OrderServices => OrderServices::build( $wpdb, $config, $shop, $cart_rules ) );
			( new BlazingSun\Store\Controller\Api\CatalogApiController( $wpdb, $config, $shop, $api_access ) )->register();
			( new BlazingSun\Store\Controller\Api\CheckoutApiController( $api_services, $api_access ) )->register();
			( new BlazingSun\Store\Controller\Api\AccountApiController( $api_services, $api_access ) )->register();
			( new BlazingSun\Store\Controller\Api\OpenApiController( $api_access ) )->register();
		} else {
			// Store off: its WordPress pages (Store, Cart, Checkout, My account) stay in Pages but are not public.
			add_action(
				'template_redirect',
				static function () use ( $config ): void {
					if ( is_page() && in_array( get_queried_object_id(), StorePages::wordpress( $config )->ids(), true ) ) {
						global $wp_query;
						$wp_query->set_404();
						status_header( 404 );
						nocache_headers();
					}
				},
				1
			);
		}
		if ( is_admin() ) {
			( new AdminController( $config, __DIR__ . '/bs-store.php' ) )->register();
		}
	}
);
