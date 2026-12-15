<?php
/**
 * Marketplace → Seller products: every product sellers added, with the moderation queue (approve / reject).
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Approving or rejecting switches the store product on or off through the marketplace rules.
 */
final class ProductsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-mp-products';

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file BS Store's main file.
	 */
	public function __construct( Configuration $config, string $plugin_file ) {
		unset( $config, $plugin_file );
	}

	/**
	 * Hooks the form handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_mp_product_status', array( $this, 'handle_status' ) );
	}

	/**
	 * Labels of the moderation statuses.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			SellerRules::PENDING_REVIEW   => __( 'Waiting for approval', 'bs-store-marketplace' ),
			SellerRules::APPROVED         => __( 'Approved', 'bs-store-marketplace' ),
			SellerRules::REJECTED_PRODUCT => __( 'Rejected', 'bs-store-marketplace' ),
		);
	}

	/**
	 * Prints the list.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only choose what is shown.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$seller = isset( $_GET['seller'] ) ? absint( wp_unslash( $_GET['seller'] ) ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$where = ( isset( self::statuses()[ $status ] ) ? array( 'status' => $status ) : array() ) + ( $seller > 0 ? array( 'id_seller' => $seller ) : array() );
		$page  = SellerProduct::paginate(
			array(
				'where'    => $where,
				'orderby'  => 'date_add',
				'order'    => 'DESC',
				'per_page' => 50,
				'paged'    => $paged,
			)
		);
		$rows  = array();
		$names = Seller::names();
		foreach ( $page['rows'] as $owned ) {
			$product = Product::find( (int) $owned->get( 'id_product' ) );
			$rows[]  = array(
				'owned'  => $owned,
				'name'   => null === $product ? '' : wp_strip_all_tags( StoreText::get( (string) $product->get( 'name' ) ) ),
				'live'   => null !== $product && 1 === (int) $product->get( 'active' ),
				'seller' => $names[ (int) $owned->get( 'id_seller' ) ] ?? '',
				'edit'   => ProductPage::url(
					array(
						'action' => 'edit',
						'id'     => (int) $owned->get( 'id_product' ),
					)
				),
			);
		}
		$bs_store_mp_view = array(
			'rows'       => $rows,
			'total'      => $page['total'],
			'paged'      => $paged,
			'status'     => $status,
			'seller'     => $seller,
			'statuses'   => self::statuses(),
			'moderation' => '1' === Marketplace::get()->config->get( 'BS_MP_MODERATION', '0' ),
			'url'        => static fn( array $args = array() ): string => OrderAdmin::url( self::SLUG, $args ),
			'notice'     => OrderAdmin::notice(),
		);
		require dirname( __DIR__, 3 ) . '/templates/admin/products.php';
	}

	/**
	 * Approve or reject one product.
	 */
	public function handle_status(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by OrderAdmin::guard() with the row id in the action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( 'bs_store_mp_product_' . $id );
		$to     = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		$back   = isset( $_POST['back'] ) ? esc_url_raw( wp_unslash( $_POST['back'] ) ) : '';
		// phpcs:enable
		$back  = '' !== $back ? $back : OrderAdmin::url( self::SLUG );
		$owned = SellerProduct::find( $id );
		if ( null === $owned || ! in_array( $to, array( SellerRules::APPROVED, SellerRules::REJECTED_PRODUCT ), true ) ) {
			OrderAdmin::redirect( $back, 'failed' );
		}
		OrderAdmin::redirect( $back, self::moderate( $owned, $to, $reason ) ? 'saved' : 'failed' );
	}

	/**
	 * Sets a product's moderation status and switches it on or off; the seller is told about a rejection.
	 *
	 * @param SellerProduct $owned  Ownership row.
	 * @param string        $to     approved | rejected.
	 * @param string        $reason Reason told to the seller.
	 */
	public static function moderate( SellerProduct $owned, string $to, string $reason ): bool {
		$owned->set( 'status', $to );
		$owned->set( 'status_reason', mb_substr( $reason, 0, 255 ) );
		$market = Marketplace::get();
		$done   = $owned->save() && $market->products->sync( $owned );
		$seller = Seller::find( (int) $owned->get( 'id_seller' ) );
		$view   = $market->products->view( $owned );
		if ( $done && null !== $seller && null !== $view && SellerRules::REJECTED_PRODUCT === $to ) {
			$market->mailer->send(
				(string) $seller->get( 'email' ),
				__( 'A product was not accepted', 'bs-store-marketplace' ),
				array_filter( array( __( 'One of your products cannot be shown in the shop. Change it and save it again, or contact us.', 'bs-store-marketplace' ), $reason ) ),
				array( __( 'Product', 'bs-store-marketplace' ) => (string) $view['name'] )
			);
		}

		return $done;
	}
}
