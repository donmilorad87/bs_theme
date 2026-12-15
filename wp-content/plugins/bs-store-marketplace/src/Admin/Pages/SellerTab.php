<?php
/**
 * Product editor, Seller tab: which seller sells the product and its moderation status.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Admin\Pages;

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Admin\Pages\ProductPage;
use BlazingSun\Store\Admin\Pages\ProductTabs\TabInterface;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Added through the bs_store_product_tabs filter. The Information tab's "Enabled" switch is the seller's own switch;
 * the product is shown only when the seller is open and the product approved as well.
 */
final class SellerTab implements TabInterface {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config Store settings.
	 */
	public function __construct( Configuration $config ) {
		unset( $config );
	}

	/**
	 * Tab id.
	 */
	public function slug(): string {
		return 'seller';
	}

	/**
	 * Tab title.
	 */
	public function title(): string {
		return __( 'Seller', 'bs-store-marketplace' );
	}

	/**
	 * Place in the tab bar: after Associations.
	 */
	public function position(): int {
		return 35;
	}

	/**
	 * Prints the fields.
	 *
	 * @param Product $product Product being edited.
	 */
	public function render( Product $product ): void {
		$owned = SellerProduct::for_product( $product->id() );
		echo '<table class="form-table" role="presentation">';
		ProductFields::select( __( 'Sold by', 'bs-store-marketplace' ), 'bs_mp_seller', array( 0 => __( 'The shop itself', 'bs-store-marketplace' ) ) + Seller::names(), ProductPage::old( 'bs_mp_seller', null === $owned ? 0 : $owned->get( 'id_seller' ) ), __( 'A seller\'s product is shown only while the seller\'s shop is open, the product is approved and "Enabled" (Information tab) is on.', 'bs-store-marketplace' ) );
		ProductFields::select( __( 'Approval', 'bs-store-marketplace' ), 'bs_mp_status', ProductsPage::statuses(), ProductPage::old( 'bs_mp_status', null === $owned ? SellerRules::APPROVED : $owned->get( 'status' ) ) );
		echo '</table>';
	}

	/**
	 * Checks the fields.
	 *
	 * @param Product             $product Product being edited.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function save( Product $product, array $input ): array {
		unset( $product );
		$seller = absint( $input['bs_mp_seller'] ?? 0 );
		$status = sanitize_key( (string) ( $input['bs_mp_status'] ?? SellerRules::APPROVED ) );
		if ( ( 0 !== $seller && null === Seller::find( $seller ) ) || ! isset( ProductsPage::statuses()[ $status ] ) ) {
			return array( 'bs_mp_seller' => __( 'Choose a seller and an approval status from the lists.', 'bs-store-marketplace' ) );
		}

		return array();
	}

	/**
	 * Writes the owner row and applies the marketplace rules to "Enabled".
	 *
	 * @param Product             $product Saved product.
	 * @param array<string,mixed> $input   Posted form.
	 * @return array<string,string>
	 */
	public function after_save( Product $product, array $input ): array {
		$seller = absint( $input['bs_mp_seller'] ?? 0 );
		$owned  = SellerProduct::for_product( $product->id() );
		if ( 0 === $seller ) {
			return null === $owned || $owned->delete() ? array() : array( 'bs_mp_seller' => __( 'The seller could not be saved. Try again.', 'bs-store-marketplace' ) );
		}
		$owned ??= new SellerProduct( array( 'id_product' => $product->id() ) );
		$owned->set( 'id_seller', $seller );
		$owned->set( 'status', sanitize_key( (string) ( $input['bs_mp_status'] ?? SellerRules::APPROVED ) ) );
		$owner = Seller::find( $seller );
		// "Enabled" is the seller's switch only while nothing else keeps the product off (else it would lose the seller's choice).
		if ( null !== $owner && SellerRules::product_live( (string) $owner->get( 'status' ), (string) $owned->get( 'status' ), true ) ) {
			$owned->set( 'seller_active', (int) $product->get( 'active' ) );
		}
		$done = $owned->save() && Marketplace::get()->products->sync( $owned );

		return $done ? array() : array( 'bs_mp_seller' => __( 'The seller could not be saved. Try again.', 'bs-store-marketplace' ) );
	}
}
