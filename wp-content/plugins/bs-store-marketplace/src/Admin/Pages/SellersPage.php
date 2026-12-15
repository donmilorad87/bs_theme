<?php
/**
 * Marketplace → Sellers: the list, one seller's details, approve / reject / suspend / reinstate with a reason that is
 * emailed, and the seller's own commission.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\CustomerViewPage;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Service\SellerCatalog;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Forms post to admin-post.php; each handler checks the store capability and its nonce.
 */
final class SellersPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-mp-sellers';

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
	 * Hooks the form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_mp_seller_status', array( $this, 'handle_status' ) );
		add_action( 'admin_post_bs_store_mp_seller_commission', array( $this, 'handle_commission' ) );
	}

	/**
	 * Labels of the statuses.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			SellerRules::PENDING   => __( 'Waiting for approval', 'bs-store-marketplace' ),
			SellerRules::ACTIVE    => __( 'Open', 'bs-store-marketplace' ),
			SellerRules::SUSPENDED => __( 'Suspended', 'bs-store-marketplace' ),
			SellerRules::REJECTED  => __( 'Rejected', 'bs-store-marketplace' ),
		);
	}

	/**
	 * Prints the list, or one seller.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only choose what is shown.
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$seller = $id > 0 ? Seller::find( $id ) : null;
		if ( null !== $seller ) {
			$this->render_seller( $seller );
			return;
		}
		$page             = Seller::paginate(
			array(
				'where'    => isset( self::statuses()[ $status ] ) ? array( 'status' => $status ) : array(),
				'orderby'  => 'date_add',
				'order'    => 'DESC',
				'per_page' => 50,
				'paged'    => $paged,
			)
		);
		$bs_store_mp_view = array(
			'rows'     => $page['rows'],
			'total'    => $page['total'],
			'paged'    => $paged,
			'status'   => $status,
			'statuses' => self::statuses(),
			'products' => static fn( Seller $s ): int => Marketplace::get()->products->count( $s ),
			'url'      => static fn( array $args = array() ): string => OrderAdmin::url( self::SLUG, $args ),
			'notice'   => OrderAdmin::notice(),
		);
		require dirname( __DIR__, 3 ) . '/templates/admin/sellers.php';
	}

	/**
	 * Prints one seller.
	 *
	 * @param Seller $seller Seller.
	 */
	private function render_seller( Seller $seller ): void {
		$market           = Marketplace::get();
		$bs_store_mp_view = array(
			'seller'       => $seller,
			'statuses'     => self::statuses(),
			'actions'      => SellerRules::actions( (string) $seller->get( 'status' ) ),
			'balance'      => array_map( array( $market->sellers, 'money' ), $market->sellers->balance( $seller ) ),
			'products'     => $market->products->count( $seller ),
			'country'      => $market->sellers->countries()[ (int) $seller->get( 'id_country' ) ] ?? '',
			'customer'     => CustomerViewPage::url( (int) $seller->get( 'id_customer' ) ),
			'shop_url'     => SellerCatalog::url( $seller ),
			'back'         => OrderAdmin::url( self::SLUG ),
			'products_url' => OrderAdmin::url( ProductsPage::SLUG, array( 'seller' => $seller->id() ) ),
			'default'      => (string) $market->config->get( 'BS_MP_COMMISSION', '10' ),
			'notice'       => OrderAdmin::notice( self::notices() ),
		);
		require dirname( __DIR__, 3 ) . '/templates/admin/seller.php';
	}

	/**
	 * Approve / reject / suspend / reinstate.
	 */
	public function handle_status(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by OrderAdmin::guard() with the seller id in the action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( 'bs_store_mp_seller_' . $id );
		$action = isset( $_POST['seller_action'] ) ? sanitize_key( wp_unslash( $_POST['seller_action'] ) ) : '';
		$reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
		// phpcs:enable
		$seller = Seller::find( $id );
		$back   = OrderAdmin::url( self::SLUG, array( 'id' => $id ) );
		if ( null === $seller || 'reapply' === $action || ! in_array( $action, SellerRules::actions( (string) $seller->get( 'status' ) ), true ) ) {
			OrderAdmin::redirect( $back, 'refused' );
		}
		OrderAdmin::redirect( $back, Marketplace::get()->sellers->change_status( $seller, $action, $reason ) ? 'saved' : 'failed' );
	}

	/**
	 * The seller's own commission ('' = default).
	 */
	public function handle_commission(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by OrderAdmin::guard() with the seller id in the action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		OrderAdmin::guard( 'bs_store_mp_seller_' . $id );
		$typed = isset( $_POST['commission'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['commission'] ) ) ) : '';
		// phpcs:enable
		$seller = Seller::find( $id );
		$back   = OrderAdmin::url( self::SLUG, array( 'id' => $id ) );
		if ( null === $seller || ( '' !== $typed && null === SellerRules::rate( $typed ) ) ) {
			OrderAdmin::redirect( $back, 'bad_rate' );
		}
		$seller->set( 'commission', str_replace( ',', '.', $typed ) );
		OrderAdmin::redirect( $back, $seller->save() ? 'saved' : 'failed' );
	}

	/**
	 * Notices of this page.
	 *
	 * @return array<string,array{type:string,text:string}>
	 */
	private static function notices(): array {
		return array(
			'refused'  => array(
				'type' => 'error',
				'text' => __( 'This change is not possible from the seller\'s current status.', 'bs-store-marketplace' ),
			),
			'bad_rate' => array(
				'type' => 'error',
				'text' => __( 'Enter the commission as a percentage from 0 to 100, or leave it empty.', 'bs-store-marketplace' ),
			),
		);
	}
}
