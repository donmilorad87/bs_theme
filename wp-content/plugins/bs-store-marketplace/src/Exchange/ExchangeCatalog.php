<?php
/**
 * Products of an exchange: which ones may be offered and asked for, and how an item is shown.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Exchange;

use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\OrderPresenter;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use BlazingSun\StoreMarketplace\Service\SellerAccess;

/**
 * A product takes part only while it is for sale (the store product is active, so its shop is open and it is
 * approved); the product asked for must also be "open to exchange".
 */
final class ExchangeCatalog {

	/**
	 * A product another seller may ask for: open to exchange, for sale, its shop open.
	 *
	 * @param int $id_product Store product.
	 * @return array{id_product:int,id_seller:int}|null
	 */
	public static function open_product( int $id_product ): ?array {
		$owned  = SellerProduct::for_product( $id_product );
		$seller = null === $owned || 1 !== (int) $owned->get( 'exchange_open' ) ? null : Seller::find( (int) $owned->get( 'id_seller' ) );
		if ( null === $seller || ! $seller->is_active() || ! self::for_sale( $id_product ) ) {
			return null;
		}

		return array(
			'id_product' => $id_product,
			'id_seller'  => $seller->id(),
		);
	}

	/**
	 * One of the seller's own products that is for sale.
	 *
	 * @param Seller $seller     Seller.
	 * @param int    $id_product Store product.
	 * @return array{id_product:int,id_seller:int}|null
	 */
	public static function own_product( Seller $seller, int $id_product ): ?array {
		return null !== SellerAccess::product( $seller, $id_product ) && self::for_sale( $id_product ) ? array(
			'id_product' => $id_product,
			'id_seller'  => $seller->id(),
		) : null;
	}

	/**
	 * Whether a combination fits a product: one of its own, or 0 for a product without combinations.
	 *
	 * @param int $id_product           Product.
	 * @param int $id_product_attribute Combination.
	 */
	public static function combination_ok( int $id_product, int $id_product_attribute ): bool {
		$ids = array_map( static fn( array $row ): int => (int) $row['id_product_attribute'], ( new ProductRepository( self::db() ) )->combinations( $id_product ) );

		return array() === $ids ? 0 === $id_product_attribute : in_array( $id_product_attribute, $ids, true );
	}

	/**
	 * The seller's products that may be offered, with their variants: id => {name, variants: ipa => label}.
	 *
	 * @param Seller $seller Seller.
	 * @return array<int,array{name:string,variants:array<int,string>}>
	 */
	public static function choices( Seller $seller ): array {
		$out = array();
		foreach ( SellerProduct::paginate(
			array(
				'where'    => array( 'id_seller' => $seller->id() ),
				'per_page' => 1000,
			)
		)['rows'] as $owned ) {
			$id      = (int) $owned->get( 'id_product' );
			$product = self::for_sale( $id ) ? Product::find( $id ) : null;
			if ( null !== $product ) {
				$out[ $id ] = array(
					'name'     => StoreText::get( (string) $product->get( 'name' ) ),
					'variants' => self::variants( $id ),
				);
			}
		}

		return $out;
	}

	/**
	 * Variants of a product: combination id => "Size: M, Colour: Red" (empty for a product without combinations).
	 *
	 * @param int $id_product Product.
	 * @return array<int,string>
	 */
	public static function variants( int $id_product ): array {
		$repo  = new ProductRepository( self::db() );
		$names = array();
		foreach ( $repo->attribute_values( $id_product ) as $value ) {
			$names[ $value['id_attribute'] ] = $value['group_name'] . ': ' . $value['name'];
		}
		$out = array();
		foreach ( $repo->combinations( $id_product ) as $row ) {
			$parts = array_map( static fn( int $id ): string => $names[ $id ] ?? '', $row['attributes'] );

			$out[ (int) $row['id_product_attribute'] ] = implode( ', ', array_filter( $parts ) );
		}

		return $out;
	}

	/**
	 * An item as both sides see it: name, variant, page, picture, current price.
	 *
	 * @param PriceService $prices               Prices of the current visitor.
	 * @param int          $id_product           Product.
	 * @param int          $id_product_attribute Combination.
	 * @return array{id:int,id_product_attribute:int,name:string,variant:string,url:string,image:string,price:float,price_formatted:string}
	 */
	public static function item( PriceService $prices, int $id_product, int $id_product_attribute ): array {
		$product = Product::find( $id_product );
		$repo    = new ProductRepository( self::db() );
		$price   = null === $product ? 0.0 : $prices->price( $id_product, $id_product_attribute )->price_incl;
		$cover   = $repo->cover_attachment_id( $id_product );

		return array(
			'id'                   => $id_product,
			'id_product_attribute' => $id_product_attribute,
			'name'                 => null === $product ? __( 'Product no longer available', 'bs-store-marketplace' ) : StoreText::get( (string) $product->get( 'name' ) ),
			'variant'              => $id_product_attribute > 0 ? ( self::variants( $id_product )[ $id_product_attribute ] ?? '' ) : '',
			'url'                  => bs_store_links()->product( $id_product, $id_product_attribute ),
			'image'                => (string) ( bs_store_image_src( $cover, 'home' )['url'] ?? '' ),
			'price'                => $price,
			'price_formatted'      => $prices->format( $price ),
		);
	}

	/**
	 * Money in the currency of an exchange.
	 *
	 * @param float $amount      Amount.
	 * @param int   $id_currency Currency.
	 */
	public static function money( float $amount, int $id_currency ): string {
		return OrderPresenter::money( $amount, $id_currency );
	}

	/**
	 * Whether a store product is for sale now.
	 *
	 * @param int $id_product Product.
	 */
	private static function for_sale( int $id_product ): bool {
		$product = $id_product > 0 ? Product::find( $id_product ) : null;

		return null !== $product && 1 === (int) $product->get( 'active' ) && 1 === (int) $product->get( 'available_for_order' );
	}

	/**
	 * WordPress database.
	 */
	private static function db(): \wpdb {
		global $wpdb;

		return $wpdb;
	}
}
