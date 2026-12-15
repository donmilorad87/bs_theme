<?php
/**
 * What the order, cart, customer and document pages share: the order services of a wp-admin request, links between
 * the pages, the posted-form guard and notices.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Service\CartRuleService;
use BlazingSun\Store\Service\CartService;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\OrderServices;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;

/**
 * Static helpers; no state besides the services built once per request.
 */
final class OrderAdmin {

	/**
	 * Services of this request, by configuration object.
	 *
	 * @var OrderServices|null
	 */
	private static ?OrderServices $services = null;

	/**
	 * Order services with vouchers, built once per request.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function services( Configuration $config ): OrderServices {
		if ( null === self::$services ) {
			global $wpdb;
			$shop           = self::shop( $config );
			$carts          = static fn( string $cookie, int $user_id ): CartService => self::cart_service( $config, $cookie, $user_id );
			self::$services = OrderServices::build( $wpdb, $config, $shop, new CartRuleService( $wpdb, $config, $shop, $carts ) );
		}

		return self::$services;
	}

	/**
	 * Cart service for a cart cookie value ("<id>:<key>") and the cart owner's WordPress user.
	 *
	 * @param Configuration $config  Store settings.
	 * @param string        $cookie  "<id_cart>:<secure_key>".
	 * @param int           $user_id WordPress user of the cart's customer, 0 for a visitor's cart.
	 */
	public static function cart_service( Configuration $config, string $cookie, int $user_id ): CartService {
		global $wpdb;
		$shop = self::shop( $config );

		return new CartService( $wpdb, $config, $shop, new PriceService( $wpdb, $config, $shop->shop_id() ), new ProductRepository( $wpdb ), new StockService( $wpdb, $config, $shop ), $cookie, $user_id );
	}

	/**
	 * Current shop.
	 *
	 * @param Configuration $config Store settings.
	 */
	public static function shop( Configuration $config ): ShopContext {
		global $wpdb;
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';

		return ShopContext::load( $wpdb, $config, $host, '/' );
	}

	/**
	 * Address of a store page.
	 *
	 * @param string                   $slug Page slug.
	 * @param array<string,int|string> $args Extra query arguments.
	 */
	public static function url( string $slug, array $args = array() ): string {
		return add_query_arg( array( 'page' => $slug ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Address of an order page.
	 *
	 * @param int $id_order Order.
	 */
	public static function order_url( int $id_order ): string {
		return self::url( 'bs-store-orders', array( 'id' => $id_order ) );
	}

	/**
	 * Stops a posted form without the capability or a valid nonce.
	 *
	 * @param string $nonce_action Nonce action.
	 */
	public static function guard( string $nonce_action ): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	/**
	 * Goes to an address with a notice code and ends the request.
	 *
	 * @param string $url    Address.
	 * @param string $notice saved | deleted | failed, or a page's own code.
	 */
	public static function redirect( string $url, string $notice ): never {
		wp_safe_redirect( add_query_arg( 'bs_store_notice', $notice, $url ) );
		exit;
	}

	/**
	 * Notice for the code a redirect left in the address.
	 *
	 * @param array<string,array{type:string,text:string}> $extra Page-specific codes.
	 * @return array{type:string,text:string}|null
	 */
	public static function notice( array $extra = array() ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of the fixed messages.
		$code  = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		$codes = $extra + array(
			'saved'   => array(
				'type' => 'success',
				'text' => __( 'Saved.', 'bs-store' ),
			),
			'deleted' => array(
				'type' => 'success',
				'text' => __( 'Deleted.', 'bs-store' ),
			),
			'failed'  => array(
				'type' => 'error',
				'text' => __( 'That did not work. Check what you entered and try again; the details are in the error log.', 'bs-store' ),
			),
		);

		return $codes[ $code ] ?? null;
	}

	/**
	 * Keeps a message for the current user's next page (an option: transients do not survive between requests here).
	 *
	 * @param string $message Message for the shop owner, plain text.
	 */
	public static function flash( string $message ): void {
		update_option( 'bs_store_flash_' . get_current_user_id(), $message, false );
	}

	/**
	 * The message kept by flash(), once; '' for none.
	 */
	public static function take_flash(): string {
		$name    = 'bs_store_flash_' . get_current_user_id();
		$message = (string) get_option( $name, '' );
		if ( '' !== $message ) {
			delete_option( $name );
		}

		return $message;
	}

	/**
	 * Leaves a trace.
	 *
	 * @param string $message What went wrong.
	 */
	public static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- failed back-office actions must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
