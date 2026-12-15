<?php
/**
 * Marketplace → Commissions: every seller's part of every order, with the commission of each line.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerOrder;

/**
 * Read-only: amounts change only through orders, their statuses and credit slips.
 */
final class EarningsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-mp-earnings';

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
	 * Nothing to hook: the page has no forms.
	 */
	public function register(): void {}

	/**
	 * Labels of a seller's order part.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			SellerOrder::NEW       => __( 'To ship', 'bs-store-marketplace' ),
			SellerOrder::SHIPPED   => __( 'Shipped', 'bs-store-marketplace' ),
			SellerOrder::DELIVERED => __( 'Delivered', 'bs-store-marketplace' ),
			SellerOrder::CANCELLED => __( 'Cancelled', 'bs-store-marketplace' ),
		);
	}

	/**
	 * Prints the list.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only choose what is shown.
		$seller = isset( $_GET['seller'] ) ? absint( wp_unslash( $_GET['seller'] ) ) : 0;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$page             = SellerOrder::paginate(
			array(
				'where'    => $seller > 0 ? array( 'id_seller' => $seller ) : array(),
				'orderby'  => 'id_mp_order',
				'order'    => 'DESC',
				'per_page' => 30,
				'paged'    => $paged,
			)
		);
		$orders           = Marketplace::get()->orders;
		$bs_store_mp_view = array(
			'rows'     => array_map( static fn( SellerOrder $part ): array => $orders->view( $part ) + array( 'id_seller' => (int) $part->get( 'id_seller' ) ), $page['rows'] ),
			'total'    => $page['total'],
			'paged'    => $paged,
			'seller'   => $seller,
			'sellers'  => Seller::names(),
			'statuses' => self::statuses(),
			'order'    => static fn( int $id ): string => OrderAdmin::order_url( $id ),
			'url'      => static fn( array $args = array() ): string => OrderAdmin::url( self::SLUG, $args ),
		);
		require dirname( __DIR__, 3 ) . '/templates/admin/earnings.php';
	}
}
