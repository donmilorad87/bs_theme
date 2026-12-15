<?php
/**
 * Stock Management: products that use warehouses, their stock per warehouse, and adding, removing and moving stock.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Sections\Stock;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\StockMvtReason;
use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\OrderStock;
use BlazingSun\Store\Service\StockManager;
use BlazingSun\Store\Service\StockReports;
use BlazingSun\Store\Service\StockService;

/**
 * Stock Management page; also prints the "warehouses are off" notice on the Warehouses list.
 */
final class StockManagementPage implements CustomScreenInterface {

	private const SLUG     = 'bs-store-stock-management';
	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Adds the stock change handler and the notice for the Warehouses list.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_stock_change', array( $this, 'handle_change' ) );
		add_action( 'admin_notices', array( $this, 'warehouses_notice' ) );
	}

	/**
	 * Prints the "warehouses are off" notice and returns true when advanced stock management is off.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Main plugin file.
	 * @param string        $title       Page title.
	 */
	public static function off_notice( Configuration $config, string $plugin_file, string $title ): bool {
		if ( '1' === $config->get( 'BS_ADVANCED_STOCK_MANAGEMENT', '0' ) ) {
			return false;
		}
		$bs_store = array( 'title' => $title );
		require dirname( $plugin_file ) . '/templates/admin/stock-off.php';

		return true;
	}

	/**
	 * Builds the stock services for a wp-admin request.
	 *
	 * @param Configuration $config Store settings.
	 * @return array{0:StockManager,1:StockService}
	 */
	public static function services( Configuration $config ): array {
		global $wpdb;
		$host    = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$manager = new StockManager( $wpdb, $config, array( new OrderStock( $wpdb ), 'client_orders' ) );

		return array( $manager, new StockService( $wpdb, $config, ShopContext::load( $wpdb, $config, $host, '/' ), $manager ) );
	}

	/**
	 * Notice above the Warehouses list (a shared list screen) while warehouses are off.
	 */
	public function warehouses_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to print a notice.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( Stock::ADVANCED_SLUGS[0] !== $page || '1' === $this->config->get( 'BS_ADVANCED_STOCK_MANAGEMENT', '0' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Warehouses are used only with advanced stock management, which is off.', 'bs-store' ),
			esc_url( add_query_arg( 'page', 'bs-store-product-preferences', admin_url( 'admin.php' ) ) ),
			esc_html__( 'Switch it on under Preferences → Products', 'bs-store' )
		);
	}

	/**
	 * Adds, removes or transfers stock.
	 */
	public function handle_change(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bs_store_stock_change' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$int     = static fn( string $key ): int => isset( $_POST[ $key ] ) ? (int) sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : 0;
		$op      = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$price   = isset( $_POST['price_te'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['price_te'] ) ) ) : 0.0;
		$usable  = isset( $_POST['usable'] );
		$product = $int( 'id_product' );
		$combo   = $int( 'id_product_attribute' );
		// phpcs:enable
		list( $manager, $stock ) = self::services( $this->config );
		$warehouse               = Warehouse::find( $int( 'id_warehouse' ) );
		$quantity                = max( 0, $int( 'quantity' ) );
		$done                    = null !== $warehouse && match ( $op ) {
			'add'      => $manager->add_product( $product, $combo, $warehouse, $quantity, $int( 'reason' ), $price, $usable ),
			'remove'   => array() !== $manager->remove_product( $product, $combo, $warehouse, $quantity, $int( 'reason' ), $usable ),
			'transfer' => $manager->transfer_between_warehouses( $product, $combo, $quantity, $warehouse->id(), $int( 'id_warehouse_to' ), $usable, isset( $_POST['usable_to'] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
			default    => false,
		};
		if ( $done ) {
			$stock->synchronize( $product );
		}
		$url = add_query_arg(
			array(
				'page'                 => self::SLUG,
				'action'               => 'manage',
				'id_product'           => $product,
				'id_product_attribute' => $combo,
				'bs_store_notice'      => $done ? 'saved' : 'failed',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Prints the list, or the stock of one product with the change forms.
	 */
	public function render(): void {
		if ( self::off_notice( $this->config, $this->plugin_file, __( 'Stock Management', 'bs-store' ) ) ) {
			return;
		}
		global $wpdb;
		$reports = new StockReports( $wpdb );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$product = isset( $_GET['id_product'] ) ? absint( wp_unslash( $_GET['id_product'] ) ) : 0;
		$combo   = isset( $_GET['id_product_attribute'] ) ? absint( wp_unslash( $_GET['id_product_attribute'] ) ) : 0;
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$code    = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		// phpcs:enable
		$info = 'manage' === $action ? $reports->product( $product, $combo ) : null;
		if ( null !== $info ) {
			$this->render_product( $reports, $info, $product, $combo, $code );
			return;
		}
		$page     = $reports->products( $search, $paged, self::PER_PAGE );
		$bs_store = array(
			'view'   => 'list',
			'rows'   => $page['rows'],
			'total'  => $page['total'],
			'pages'  => (int) ceil( $page['total'] / self::PER_PAGE ),
			'paged'  => $paged,
			'search' => $search,
			'slug'   => self::SLUG,
		);
		require dirname( $this->plugin_file ) . '/templates/admin/stock-management.php';
	}

	/**
	 * Prints the stock of one product or combination and the add / remove / transfer forms.
	 *
	 * @param StockReports          $reports Lists.
	 * @param array<string,string>  $info    Product name, reference, combination.
	 * @param int                   $product Product.
	 * @param int                   $combo   Combination.
	 * @param string                $code    Notice code.
	 */
	private function render_product( StockReports $reports, array $info, int $product, int $combo, string $code ): void {
		$reasons  = StockMvtReason::paginate( array( 'per_page' => 200 ) )['rows'];
		$by_sign  = static function ( int $sign ) use ( $reasons ): array {
			$list = array();
			foreach ( $reasons as $reason ) {
				if ( $sign === (int) $reason->get( 'sign' ) ) {
					$list[ $reason->id() ] = (string) $reason->get( 'name' );
				}
			}

			return $list;
		};
		$bs_store = array(
			'view'        => 'product',
			'slug'        => self::SLUG,
			'info'        => $info,
			'product'     => $product,
			'combo'       => $combo,
			'warehouses'  => $reports->by_warehouse( $product, $combo ),
			'reasons_in'  => $by_sign( 1 ),
			'reasons_out' => $by_sign( -1 ),
			'default_in'  => (int) $this->config->get( 'BS_STOCK_MVT_INC_REASON_DEFAULT', '1' ),
			'default_out' => (int) $this->config->get( 'BS_STOCK_MVT_DEC_REASON_DEFAULT', '2' ),
			'notice'      => match ( $code ) {
				'saved'  => array(
					'type' => 'success',
					'text' => __( 'Stock updated.', 'bs-store' ),
				),
				'failed' => array(
					'type' => 'error',
					'text' => __( 'Nothing changed. Check the quantity: a warehouse cannot give more than it holds, and a transfer needs two different warehouses.', 'bs-store' ),
				),
				default  => null,
			},
		);
		require dirname( $this->plugin_file ) . '/templates/admin/stock-management.php';
	}
}
