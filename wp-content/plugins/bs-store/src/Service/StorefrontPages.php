<?php
/**
 * What each storefront list page shows (store home, category, brands, suppliers, new products, prices drop, search, cart).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Model\Store;

/**
 * Every method returns a view: an array the templates read. Common keys: template, title, meta_description,
 * canonical, image (media-library id for social cards), og_type, breadcrumb (label/url pairs), schema (graph nodes).
 * Texts are not escaped here; templates escape them.
 */
final class StorefrontPages {

	/** Sort orders a visitor may choose ('position' = the shop's own order). */
	public const SORTS = array( 'position', 'name:asc', 'name:desc', 'price:asc', 'price:desc', 'date_add:desc' );

	/** BS_PRODUCTS_ORDER_BY values (thirty bees numbering) => sort key. */
	private const ORDER_BY = array(
		0 => 'name',
		1 => 'price',
		2 => 'date_add',
		3 => 'date_upd',
		4 => 'position',
		7 => 'reference',
	);

	/**
	 * Constructor.
	 *
	 * @param Configuration     $config    Store settings.
	 * @param ProductRepository $products  Products.
	 * @param CatalogRepository $catalog   Categories, brands, suppliers.
	 * @param ProductPresenter  $presenter Product cards.
	 * @param StoreLinks        $links     Store URLs.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly ProductRepository $products,
		private readonly CatalogRepository $catalog,
		private readonly ProductPresenter $presenter,
		private readonly StoreLinks $links
	) {}

	/**
	 * Sort order to use: the requested one when allowed, else the shop's default (BS_PRODUCTS_ORDER_BY / _WAY).
	 *
	 * @param string $requested Requested key, e.g. "price:asc"; '' for none.
	 */
	public function order( string $requested ): string {
		if ( in_array( $requested, self::SORTS, true ) ) {
			return $requested;
		}
		$key = self::ORDER_BY[ (int) $this->config->get( 'BS_PRODUCTS_ORDER_BY', '4' ) ] ?? 'position';

		return 'position' === $key ? $key : $key . ':' . ( '1' === $this->config->get( 'BS_PRODUCTS_ORDER_WAY', '0' ) ? 'desc' : 'asc' );
	}

	/**
	 * Store home: products of the Home category, then the newest products.
	 *
	 * @return array<string,mixed>
	 */
	public function home(): array {
		$featured = $this->products->by_category( $this->home_category(), 1, $this->per_page(), 'position' );
		$latest   = $this->products->listing( array( 'new_since' => $this->new_since() ), 1, 8 );
		$cards    = $this->presenter->cards( $featured['rows'] );

		return array(
			'template'   => 'home',
			'title'      => __( 'Shop', 'bs-store' ),
			'canonical'  => $this->links->home(),
			'breadcrumb' => $this->crumbs( array() ),
			'featured'   => $cards,
			'latest'     => $this->presenter->cards( $latest['rows'] ),
			'categories' => $this->category_tiles( $this->home_category() ),
			'schema'     => array( StoreSchema::item_list( $cards ) ),
		) + $this->seo_defaults();
	}

	/**
	 * Category page; null when the category is not shown.
	 *
	 * @param int    $id    Category id.
	 * @param int    $page  Page number.
	 * @param string $order Sort key.
	 * @return array<string,mixed>|null
	 */
	public function category( int $id, int $page, string $order ): ?array {
		$row = $this->catalog->category( $id );
		if ( null === $row || 1 !== (int) $row['active'] ) {
			return null;
		}
		$tail = array();
		foreach ( $this->catalog->chain( $id ) as $parent ) {
			if ( (int) $parent['level_depth'] > 1 ) {
				$tail[] = array(
					'label' => StoreText::get( (string) $parent['name'] ),
					'url'   => $this->links->category( (int) $parent['id_category'] ),
				);
			}
		}
		$view = array(
			'template'         => 'category',
			'title'            => StoreText::get( (string) $row['name'] ),
			'description'      => StoreText::get( (string) $row['description'] ),
			'category_image'   => (int) $row['id_image'],
			'subcategories'    => $this->category_tiles( $id ),
			'canonical'        => $this->links->category( $id ),
			'breadcrumb'       => $this->crumbs( $tail ),
			'meta_title'       => StoreText::get( (string) $row['meta_title'] ),
			'meta_description' => StoreText::get( (string) $row['meta_description'] ),
			'image'            => (int) $row['id_image'],
		);

		return $this->with_products( $view, $this->products->by_category( $id, $page, $this->per_page(), $order ), $page, $order );
	}

	/**
	 * New products, prices drop, best sellers or search results.
	 *
	 * @param string $route new_products | prices_drop | best_sales | search.
	 * @param int    $page  Page number.
	 * @param string $order Sort key.
	 * @param string $term  Words searched (search only).
	 * @return array<string,mixed>
	 */
	public function listing( string $route, int $page, string $order, string $term = '' ): array {
		$now                          = current_time( 'mysql' );
		list( $title, $filter, $url ) = match ( $route ) {
			'new_products' => array( __( 'New products', 'bs-store' ), array( 'new_since' => $this->new_since() ), $this->links->new_products() ),
			'prices_drop'  => array( __( 'Price drops', 'bs-store' ), array( 'prices_drop' => $now ), $this->links->prices_drop() ),
			'best_sales'   => array( __( 'Best sellers', 'bs-store' ), array( 'best_sales' => true ), $this->links->best_sales() ),
			/* translators: %s: words the visitor searched for. */
			default        => array( '' === $term ? __( 'Search the shop', 'bs-store' ) : sprintf( __( 'Search results for "%s"', 'bs-store' ), $term ), array( 'search' => $term ), $this->links->search( $term ) ),
		};
		$result = '' === $term && 'search' === $route
			? array(
				'rows'  => array(),
				'total' => 0,
			)
			: $this->products->listing( $filter, $page, $this->per_page(), $order );
		$view   = array(
			'template'   => 'listing',
			'route'      => $route,
			'title'      => $title,
			'term'       => $term,
			'canonical'  => $url,
			'noindex'    => 'search' === $route,
			'breadcrumb' => $this->crumbs(
				array(
					array(
						'label' => $title,
						'url'   => $url,
					),
				)
			),
		);

		return $this->with_products( $view, $result, $page, $order );
	}

	/**
	 * List of brands or suppliers.
	 *
	 * @param string $kind manufacturer | supplier.
	 * @return array<string,mixed>
	 */
	public function brands( string $kind ): array {
		$title = 'supplier' === $kind ? __( 'Suppliers', 'bs-store' ) : __( 'Brands', 'bs-store' );
		$url   = 'supplier' === $kind ? $this->links->suppliers() : $this->links->manufacturers();
		$items = array();
		foreach ( $this->catalog->brands( $kind ) as $row ) {
			$id      = (int) $row[ 'id_' . $kind ];
			$items[] = array(
				'name'        => StoreText::get( (string) $row['name'] ),
				'url'         => 'supplier' === $kind ? $this->links->supplier( $id ) : $this->links->manufacturer( $id ),
				'image'       => (int) $row['id_image'],
				'description' => StoreText::get( (string) ( $row['short_description'] ?? '' ) ),
			);
		}

		return array(
			'template'   => 'brands',
			'kind'       => $kind,
			'title'      => $title,
			'items'      => $items,
			'canonical'  => $url,
			'breadcrumb' => $this->crumbs(
				array(
					array(
						'label' => $title,
						'url'   => $url,
					),
				)
			),
			'schema'     => array(),
		) + $this->seo_defaults();
	}

	/**
	 * One brand or supplier with its products; null when it is not shown.
	 *
	 * @param string $kind  manufacturer | supplier.
	 * @param int    $id    Id.
	 * @param int    $page  Page number.
	 * @param string $order Sort key.
	 * @return array<string,mixed>|null
	 */
	public function brand( string $kind, int $id, int $page, string $order ): ?array {
		$row = $this->catalog->brand( $kind, $id );
		if ( null === $row || 1 !== (int) $row['active'] ) {
			return null;
		}
		$list = array(
			'label' => 'supplier' === $kind ? __( 'Suppliers', 'bs-store' ) : __( 'Brands', 'bs-store' ),
			'url'   => 'supplier' === $kind ? $this->links->suppliers() : $this->links->manufacturers(),
		);
		$url  = 'supplier' === $kind ? $this->links->supplier( $id ) : $this->links->manufacturer( $id );
		$name = StoreText::get( (string) $row['name'] );
		$view = array(
			'template'         => 'brand',
			'kind'             => $kind,
			'title'            => $name,
			'description'      => StoreText::get( (string) $row['description'] ),
			'brand_image'      => (int) $row['id_image'],
			'canonical'        => $url,
			'breadcrumb'       => $this->crumbs(
				array(
					$list,
					array(
						'label' => $name,
						'url'   => $url,
					),
				)
			),
			'meta_title'       => StoreText::get( (string) $row['meta_title'] ),
			'meta_description' => StoreText::get( (string) $row['meta_description'] ),
			'image'            => (int) $row['id_image'],
		);

		return $this->with_products( $view, $this->products->listing( array( $kind => $id ), $page, $this->per_page(), $order ), $page, $order );
	}

	/**
	 * Cart page: the lines are filled in by the browser from the cart API.
	 *
	 * @return array<string,mixed>
	 */
	public function cart(): array {
		return array(
			'template'   => 'cart',
			'title'      => __( 'Your cart', 'bs-store' ),
			'canonical'  => $this->links->cart(),
			'noindex'    => true,
			'breadcrumb' => $this->crumbs(
				array(
					array(
						'label' => __( 'Your cart', 'bs-store' ),
						'url'   => $this->links->cart(),
					),
				)
			),
			'checkout'   => $this->links->checkout(),
			'schema'     => array(),
		) + $this->seo_defaults();
	}

	/**
	 * Our stores (thirty bees' store locator): the enabled stores with address, hours and picture, and a Google map
	 * when an API key is set and BS_STORES_SIMPLIFIED is off. Null (404) when no store is enabled.
	 *
	 * @return array<string,mixed>|null
	 */
	public function stores(): ?array {
		$rows = Store::paginate(
			array(
				'where'    => array( 'active' => 1 ),
				'orderby'  => 'name',
				'order'    => 'ASC',
				'per_page' => 200,
			)
		)['rows'];
		if ( array() === $rows ) {
			return null;
		}
		$stores = array_map( array( $this, 'store_card' ), $rows );
		$key    = trim( (string) $this->config->get( 'BS_GOOGLE_MAPS_API_KEY', '' ) );
		$title  = __( 'Our stores', 'bs-store' );
		$icon   = wp_get_attachment_image_url( (int) $this->config->get( 'BS_STORES_ICON', '0' ), 'thumbnail' );

		return array(
			'template'   => 'stores',
			'title'      => $title,
			'canonical'  => $this->links->stores(),
			'breadcrumb' => $this->crumbs(
				array(
					array(
						'label' => $title,
						'url'   => $this->links->stores(),
					),
				)
			),
			'schema'     => array(),
			'stores'     => $stores,
			'map'        => '' === $key || '1' === $this->config->get( 'BS_STORES_SIMPLIFIED', '0' ) ? null : array(
				'key'     => $key,
				'lat'     => (float) $this->config->get( 'BS_STORES_CENTER_LAT', '0' ),
				'lng'     => (float) $this->config->get( 'BS_STORES_CENTER_LONG', '0' ),
				'icon'    => is_string( $icon ) ? $icon : '',
				'markers' => StoreLocator::markers( $stores ),
			),
		) + $this->seo_defaults();
	}

	/**
	 * What the stores page shows of one store.
	 *
	 * @param Store $store Store.
	 * @return array<string,mixed>
	 */
	private function store_card( Store $store ): array {
		$country = Country::find( (int) $store->get( 'id_country' ) );
		$state   = State::find( (int) $store->get( 'id_state' ) );
		$lines   = array_filter(
			array(
				(string) $store->get( 'address1' ),
				(string) $store->get( 'address2' ),
				trim( $store->get( 'postcode' ) . ' ' . $store->get( 'city' ) ),
				null === $state ? '' : (string) $state->get( 'name' ),
				null === $country ? '' : StoreText::get( (string) $country->get( 'name' ) ),
			)
		);

		return array(
			'name'      => StoreText::get( (string) $store->get( 'name' ) ),
			'lines'     => array_values( $lines ),
			'address'   => implode( ', ', $lines ),
			'phone'     => (string) $store->get( 'phone' ),
			'fax'       => (string) $store->get( 'fax' ),
			'email'     => (string) $store->get( 'email' ),
			'hours'     => StoreLocator::hours( (string) $store->get( 'hours' ) ),
			'image'     => (int) $store->get( 'id_image' ),
			'note'      => StoreText::get( (string) $store->get( 'note' ) ),
			'latitude'  => (string) $store->get( 'latitude' ),
			'longitude' => (string) $store->get( 'longitude' ),
		);
	}

	/**
	 * Page shown while the shop is closed.
	 *
	 * @return array<string,mixed>
	 */
	public function maintenance(): array {
		return array(
			'template'   => 'maintenance',
			'title'      => __( 'The shop is closed for maintenance', 'bs-store' ),
			'canonical'  => '',
			'noindex'    => true,
			'breadcrumb' => array(),
			'schema'     => array(),
		) + $this->seo_defaults();
	}

	/**
	 * Product cards of a product list block that does not show the page's own list.
	 *
	 * @param string $source   featured (Home category) | category | new | sale | manual.
	 * @param int    $category Category id (source category; 0 = Home category).
	 * @param int[]  $ids      Products in this order (source manual).
	 * @param int    $limit    Most products.
	 * @param string $order    Sort key, '' for the shop's default.
	 * @return array<int,array<string,mixed>>
	 */
	public function block_cards( string $source, int $category, array $ids, int $limit, string $order ): array {
		$order    = $this->order( $order );
		$category = 'category' === $source && $category > 0 ? $category : $this->home_category();
		$rows     = match ( $source ) {
			'featured', 'category' => $this->shown( $category ) ? $this->products->by_category( $category, 1, $limit, $order )['rows'] : array(),
			'new'                  => $this->products->listing( array( 'new_since' => $this->new_since() ), 1, $limit, $order )['rows'],
			'sale'                 => $this->products->listing( array( 'prices_drop' => current_time( 'mysql' ) ), 1, $limit, $order )['rows'],
			'manual'               => $this->picked( array_slice( $ids, 0, $limit ) ),
			default                => array(),
		};

		return $this->presenter->cards( $rows );
	}

	/**
	 * Whether a category is enabled and the visitor may see it.
	 *
	 * @param int $id Category id.
	 */
	private function shown( int $id ): bool {
		$row = $this->catalog->category( $id );

		return null !== $row && 1 === (int) $row['active'] && $this->catalog->visible( $id );
	}

	/**
	 * Enabled products the visitor may see, in the given order.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int,\BlazingSun\Store\Model\Product>
	 */
	private function picked( array $ids ): array {
		$rows = array();
		foreach ( $ids as $id ) {
			$product = $this->products->find( $id );
			if ( null !== $product && 1 === (int) $product->get( 'active' ) && $this->products->visible( $id ) ) {
				$rows[] = $product;
			}
		}

		return $rows;
	}

	/**
	 * Products per list page (BS_PRODUCTS_PER_PAGE).
	 */
	public function per_page(): int {
		return max( 1, min( 100, (int) $this->config->get( 'BS_PRODUCTS_PER_PAGE', '12' ) ) );
	}

	/**
	 * Breadcrumb: site home, store home, then the given crumbs.
	 *
	 * @param array<int,array{label:string,url:string}> $tail Crumbs below the store home.
	 * @return array<int,array{label:string,url:string}>
	 */
	public function crumbs( array $tail ): array {
		return array_merge(
			array(
				array(
					'label' => __( 'Home', 'bs-store' ),
					'url'   => home_url( '/' ),
				),
				array(
					'label' => __( 'Shop', 'bs-store' ),
					'url'   => $this->links->home(),
				),
			),
			$tail
		);
	}

	/**
	 * Adds a page of product cards, the pagination and the ItemList node to a view.
	 *
	 * @param array<string,mixed>                       $view   View.
	 * @param array{rows:array<int,mixed>,total:int}    $result One page of products.
	 * @param int                                       $page   Page number.
	 * @param string                                    $order  Sort key.
	 * @return array<string,mixed>
	 */
	private function with_products( array $view, array $result, int $page, string $order ): array {
		$cards = $this->presenter->cards( $result['rows'] );
		$pages = (int) ceil( $result['total'] / $this->per_page() );

		return array(
			'products'      => $cards,
			'total'         => $result['total'],
			'page'          => max( 1, min( $page, max( 1, $pages ) ) ),
			'pages'         => $pages,
			'order'         => $order,
			'order_default' => $this->order( '' ),
			'sorts'         => self::SORTS,
			'schema'        => array() === $cards ? array() : array( StoreSchema::item_list( $cards ) ),
		) + $view + $this->seo_defaults();
	}

	/**
	 * Subcategory tiles of a category.
	 *
	 * @param int $id Category id.
	 * @return array<int,array{name:string,url:string,image:int}>
	 */
	public function category_tiles( int $id ): array {
		return array_map(
			fn( array $row ): array => array(
				'name'  => StoreText::get( (string) $row['name'] ),
				'url'   => $this->links->category( (int) $row['id_category'] ),
				'image' => (int) $row['id_image'],
			),
			$this->catalog->children( $id )
		);
	}

	/**
	 * Keys every view has, with their empty values.
	 *
	 * @return array<string,mixed>
	 */
	private function seo_defaults(): array {
		return array(
			'meta_title'       => '',
			'meta_description' => '',
			'image'            => 0,
			'og_type'          => 'website',
			'noindex'          => false,
		);
	}

	/**
	 * Id of the Home category (the top of the catalog shown on the store home).
	 */
	public function home_category(): int {
		foreach ( $this->catalog->children( 1 ) as $row ) {
			if ( 1 === (int) $row['is_root_category'] ) {
				return (int) $row['id_category'];
			}
		}

		return 2;
	}

	/**
	 * Date from which a product counts as new.
	 */
	private function new_since(): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( current_time( 'mysql' ) ) - max( 0, (int) $this->config->get( 'BS_NB_DAYS_NEW_PRODUCT', '20' ) ) * DAY_IN_SECONDS );
	}
}
