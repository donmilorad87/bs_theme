<?php
/**
 * Plugs the marketplace into BS Store: the Marketplace menu section, the product editor tab, the store templates,
 * "Sold by" on product pages and cart lines, the stock guard for closed shops, the sitemap.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Controller;

use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StoreSitemap;
use BlazingSun\StoreMarketplace\Admin\Pages\SellerTab;
use BlazingSun\StoreMarketplace\Admin\Sections\Marketplace as MarketplaceSection;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use BlazingSun\StoreMarketplace\Service\SellerCatalog;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Only the store's own extension points (filters and actions) are used; nothing of the store is replaced.
 */
final class ExtensionController {

	/** Store templates this plugin ships (templates/public/<name>.php); a theme copy under bs-store/ still wins. */
	public const TEMPLATES = array( 'marketplace-seller', 'marketplace-seller-apply', 'marketplace-seller-dashboard', 'marketplace-seller-products', 'marketplace-seller-product', 'marketplace-seller-orders', 'marketplace-seller-order', 'marketplace-seller-payouts', 'marketplace-seller-profile', 'marketplace-shop', 'marketplace-sold-by', 'marketplace-seller-exchanges', 'marketplace-seller-exchange', 'marketplace-seller-exchange-offer', 'marketplace-seller-exchange-checkout', 'marketplace-exchange-button', 'marketplace-exchange-items', 'marketplace-exchange-offer-fields' );

	/**
	 * Constructor.
	 *
	 * @param SellerCatalog $catalog Public reads (owner of a product).
	 */
	public function __construct( private readonly SellerCatalog $catalog ) {}

	/**
	 * Hooks into WordPress, BS Store and the theme.
	 */
	public function register(): void {
		add_filter( 'bs_store_section_classes', array( $this, 'section' ) );
		add_filter( 'bs_store_product_tabs', array( $this, 'tab' ) );
		add_filter( 'bs_store_template_path', array( $this, 'template_path' ), 10, 2 );
		add_filter( 'bs_store_stock_is_available', array( $this, 'stock' ), 20, 2 );
		add_action( 'bs_store_product_buy', array( $this, 'sold_by' ), 5 );
		add_filter( 'bs_store_cart_summary', array( $this, 'cart_summary' ) );
		add_filter( 'bs_sitemap_urls', array( $this, 'sitemap_urls' ), 20, 3 );
	}

	/**
	 * Filter bs_store_section_classes: the Marketplace menu section of the store.
	 *
	 * @param mixed $classes Section classes by slug.
	 * @return array<string,string>
	 */
	public function section( $classes ): array {
		return ( is_array( $classes ) ? $classes : array() ) + array( 'marketplace' => MarketplaceSection::class );
	}

	/**
	 * Filter bs_store_product_tabs: the Seller tab of the product editor.
	 *
	 * @param mixed $classes Tab classes.
	 * @return string[]
	 */
	public function tab( $classes ): array {
		$classes   = is_array( $classes ) ? $classes : array();
		$classes[] = SellerTab::class;

		return $classes;
	}

	/**
	 * Filter bs_store_template_path: this plugin's templates, unless the theme has its own copy.
	 *
	 * @param mixed $path Path found by the store.
	 * @param mixed $name Template name.
	 */
	public function template_path( $path, $name ): string {
		$path = (string) $path;
		if ( ! in_array( $name, self::TEMPLATES, true ) || '' !== locate_template( 'bs-store/' . $name . '.php' ) ) {
			return $path;
		}

		return dirname( __DIR__, 2 ) . '/templates/public/' . $name . '.php';
	}

	/**
	 * Filter bs_store_stock_is_available: a product of a shop that is not open, or not approved, cannot be bought
	 * (also when it is still in a cart from before).
	 *
	 * @param mixed $available  Decision so far (null = the stock decides).
	 * @param mixed $id_product Product.
	 * @return mixed
	 */
	public function stock( $available, $id_product ) {
		$owned = SellerProduct::for_product( (int) $id_product );
		if ( null === $owned ) {
			return $available;
		}
		$seller = $this->catalog->owner( (int) $id_product );

		return null !== $seller && SellerRules::product_live( (string) $seller->get( 'status' ), (string) $owned->get( 'status' ), true ) ? $available : false;
	}

	/**
	 * Action bs_store_product_buy: "Sold by <shop>" above the buy form of a seller's product. Same for every visitor,
	 * so the page can stay in the static cache.
	 *
	 * @param mixed $args Product view.
	 */
	public function sold_by( $args ): void {
		$seller = is_array( $args ) ? $this->catalog->owner( (int) ( $args['id'] ?? 0 ) ) : null;
		if ( null !== $seller && $seller->is_active() ) {
			bs_store_template_part(
				'marketplace-sold-by',
				array(
					'name' => (string) $seller->get( 'shop_name' ),
					'url'  => SellerCatalog::url( $seller ),
				)
			);
		}
	}

	/**
	 * Filter bs_store_cart_summary: each line of a seller's product gets "seller" ({id, name, url}) and a
	 * "Sold by" entry in its personalisations, which the store's cart page and mini-cart already print.
	 *
	 * @param mixed $summary Cart summary.
	 * @return mixed
	 */
	public function cart_summary( $summary ) {
		if ( ! is_array( $summary ) || ! is_array( $summary['items'] ?? null ) ) {
			return $summary;
		}
		foreach ( $summary['items'] as $index => $item ) {
			$seller = is_array( $item ) ? $this->catalog->owner( (int) ( $item['id_product'] ?? 0 ) ) : null;
			if ( null === $seller ) {
				continue;
			}
			$summary['items'][ $index ]['seller']           = array(
				'id'   => $seller->id(),
				'name' => (string) $seller->get( 'shop_name' ),
				'url'  => SellerCatalog::url( $seller ),
			);
			$summary['items'][ $index ]['customizations'][] = array(
				'name'  => __( 'Sold by', 'bs-store-marketplace' ),
				'value' => (string) $seller->get( 'shop_name' ),
			);
		}

		return $summary;
	}

	/**
	 * Filter bs_sitemap_urls of the theme: the pages of open shops in the store's sitemap.
	 *
	 * @param mixed  $urls Addresses so far.
	 * @param string $type Sitemap type.
	 * @param string $lang Two-letter language code ('' for a single-language site).
	 * @return mixed
	 */
	public function sitemap_urls( $urls, $type, $lang ) {
		if ( StoreSitemap::TYPE !== $type || ! is_array( $urls ) ) {
			return $urls;
		}
		$list = array();
		foreach ( Seller::paginate(
			array(
				'where'    => array( 'status' => SellerRules::ACTIVE ),
				'per_page' => 5000,
			)
		)['rows'] as $seller ) {
			$list[] = array(
				'loc'     => SellerCatalog::url( $seller ),
				'lastmod' => StoreSitemap::lastmod( (string) $seller->get( 'date_upd' ), wp_timezone() ),
			);
		}
		$roots = StoreLinks::language_roots();
		if ( isset( $roots[ $lang ] ) && function_exists( 'bs_get_language_home_url' ) ) {
			$list = StoreSitemap::localize( $list, trailingslashit( bs_get_language_home_url() ), $roots[ $lang ] );
		}

		return array_merge( $urls, $list );
	}
}
