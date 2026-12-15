<?php
/**
 * The catalogue as the store API shows it: config, categories, products, brands, suppliers, countries, suggestions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Api;

use BlazingSun\Store\Service\Images\StoreImages;
use BlazingSun\Store\Model\Country;
use BlazingSun\Store\Model\Currency;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\State;
use BlazingSun\Store\Service\CatalogRepository;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceContext;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductPage;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StoreText;

/**
 * Built per request for the caller's customer groups. Prices are the caller's (PriceService::default_context(): the
 * signed-in customer's group, else the visitors' group; default country and currency — the store has one currency
 * for carts and orders). Nothing a group may not see is returned: see CatalogReader.
 */
final class CatalogApi {

	/** Image sizes handed out for every image. */
	public const IMAGE_SIZES = array( 'thumbnail', 'medium', 'large', 'full' );

	/** Suggestions returned by suggest(). */
	private const SUGGESTIONS = 8;

	/** Most categories one tree holds. */
	private const MAX_TREE = 5000;

	/**
	 * Groups allowed per category, read on first use.
	 *
	 * @var array<int,int[]>|null
	 */
	private ?array $access = null;

	/**
	 * Constructor.
	 *
	 * @param Configuration     $config     Store settings.
	 * @param CatalogRepository $catalog    Categories, brands, suppliers.
	 * @param ProductRepository $products   Products.
	 * @param ProductPresenter  $presenter  Cards and prices.
	 * @param ProductPage       $page       Product page view.
	 * @param PriceService      $prices     Prices.
	 * @param StoreLinks        $links      Store URLs.
	 * @param CatalogReader     $reader     Filtered lists and group access.
	 * @param ApiSerializer     $serializer JSON shapes.
	 * @param int[]             $groups     Caller's customer groups.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly CatalogRepository $catalog,
		private readonly ProductRepository $products,
		private readonly ProductPresenter $presenter,
		private readonly ProductPage $page,
		private readonly PriceService $prices,
		private readonly StoreLinks $links,
		private readonly CatalogReader $reader,
		private readonly ApiSerializer $serializer,
		private readonly array $groups
	) {}

	/**
	 * Image with its sizes, null when the attachment has none.
	 *
	 * @param int    $id  Media-library id.
	 * @param string $alt Alternative text.
	 * @return array<string,mixed>|null
	 */
	public static function image( int $id, string $alt ): ?array {
		$sizes = array();
		foreach ( $id > 0 ? self::IMAGE_SIZES : array() as $size ) {
			$src = wp_get_attachment_image_src( $id, $size );
			if ( is_array( $src ) ) {
				$sizes[ $size ] = array(
					'url'    => (string) $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}

		return array() === $sizes ? null : array(
			'id'    => $id,
			'alt'   => $alt,
			'sizes' => $sizes,
			// Store image types (cart, small, medium, home, large, thickbox, category, …) with url, width, height, mime and the WebP/AVIF copy.
			'types' => StoreImages::current()->all_types( $id ),
		);
	}

	/**
	 * Id of the Home category (top of the catalogue).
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
	 * Whether the caller may see a category: enabled with all its parents, below Root, open to one of their groups.
	 *
	 * @param int $id Category.
	 */
	public function category_visible( int $id ): bool {
		$chain = $this->catalog->chain( $id );
		$last  = end( $chain );
		if ( false === $last || (int) $last['id_category'] !== $id || (int) $last['level_depth'] < 1 ) {
			return false;
		}
		foreach ( $chain as $row ) {
			if ( (int) $row['level_depth'] >= 1 && 1 !== (int) $row['active'] ) {
				return false;
			}
		}
		$this->access ??= $this->reader->category_groups();

		return array() !== array_intersect( $this->access[ $id ] ?? array(), $this->groups );
	}

	/**
	 * Visible subcategories of a category, or the whole tree below it (each node with "children").
	 *
	 * @param int  $id_parent Parent category.
	 * @param bool $tree      Whole tree.
	 * @return array<int,array<string,mixed>>
	 */
	public function categories( int $id_parent, bool $tree ): array {
		if ( ! $tree ) {
			return $this->visible_children( $id_parent );
		}
		$flat  = array();
		$queue = array( $id_parent );
		// Breadth first without recursion; each category is taken once, and the list is capped.
		for ( $i = 0; $i < self::MAX_TREE && isset( $queue[ $i ] ); $i++ ) {
			foreach ( $this->visible_children( $queue[ $i ] ) as $node ) {
				if ( ! isset( $flat[ $node['id'] ] ) && count( $flat ) < self::MAX_TREE ) {
					$flat[ $node['id'] ] = $node + array( 'children' => array() );
					$queue[]             = $node['id'];
				}
			}
		}
		// Deepest first: a node is complete before it is put under its parent.
		foreach ( array_reverse( array_keys( $flat ) ) as $id ) {
			$up = $flat[ $id ]['parent'];
			if ( isset( $flat[ $up ] ) ) {
				array_unshift( $flat[ $up ]['children'], $flat[ $id ] );
			}
		}

		return array_values( array_filter( $flat, static fn( array $node ): bool => $node['parent'] === $id_parent ) );
	}

	/**
	 * One visible category with its visible subcategories; null when hidden.
	 *
	 * @param int $id Category.
	 * @return array<string,mixed>|null
	 */
	public function category( int $id ): ?array {
		$row = $this->catalog->category( $id );
		if ( null === $row || ! $this->category_visible( $id ) ) {
			return null;
		}
		$children = $this->visible_children( $id );

		return $this->serializer->category( $row, $this->links->category( $id ), count( $children ) ) + array( 'children' => $children );
	}

	/**
	 * One page of product cards.
	 *
	 * @param array<string,mixed> $filter   CatalogReader::where() filter.
	 * @param int                 $page     Page.
	 * @param int                 $per_page Page size.
	 * @param string              $sort     CatalogReader::SORTS key.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function products( array $filter, int $page, int $per_page, string $sort ): array {
		$result = $this->reader->products( $filter, $this->groups, $page, $per_page, $sort );

		return array(
			'items' => $this->cards( $result['rows'] ),
			'total' => $result['total'],
		);
	}

	/**
	 * Full product the caller may see; null otherwise.
	 *
	 * @param int $id Product.
	 * @return array<string,mixed>|null
	 */
	public function product( int $id ): ?array {
		$product = $id > 0 && $this->reader->product_visible( $id, $this->groups ) ? $this->products->find( $id ) : null;
		if ( null === $product ) {
			return null;
		}
		$view = $this->page->view( $product );
		$raw  = array();
		foreach ( (array) $view['picker']['combinations'] as $combination ) {
			$raw[ (int) $combination['id'] ] = $this->raw_price( $product, (int) $combination['id'] );
		}
		$accessories = array_values( array_filter( $this->products->accessories( $id ), fn( Product $p ): bool => $this->reader->product_visible( $p->id(), $this->groups ) ) );
		$own         = $this->raw_price( $product, (int) $product->get( 'cache_default_attribute' ) );

		return $this->serializer->product(
			$view,
			array(
				'slug'         => (string) $product->get( 'link_rewrite' ),
				'regular'      => $own['regular'],
				'tax_included' => $this->tax_included(),
				'combinations' => $raw,
				'accessories'  => $this->cards( $accessories ),
			)
		);
	}

	/**
	 * Id of a product by its friendly URL, 0 when none.
	 *
	 * @param string $slug Friendly URL.
	 */
	public function product_id_by_slug( string $slug ): int {
		return $this->products->id_by_rewrite( $slug );
	}

	/**
	 * One page of enabled manufacturers or suppliers.
	 *
	 * @param string $kind     manufacturer | supplier.
	 * @param int    $page     Page.
	 * @param int    $per_page Page size.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function brands( string $kind, int $page, int $per_page ): array {
		$rows = $this->catalog->brands( $kind );

		return array(
			'items' => array_map( fn( array $row ): array => $this->brand_row( $kind, $row, false ), array_slice( $rows, ( $page - 1 ) * $per_page, $per_page ) ),
			'total' => count( $rows ),
		);
	}

	/**
	 * One enabled manufacturer or supplier; null otherwise.
	 *
	 * @param string $kind manufacturer | supplier.
	 * @param int    $id   Id.
	 * @return array<string,mixed>|null
	 */
	public function brand( string $kind, int $id ): ?array {
		$row = $this->catalog->brand( $kind, $id );

		return null === $row || 1 !== (int) $row['active'] ? null : $this->brand_row( $kind, $row, true );
	}

	/**
	 * Enabled countries with their states and address rules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function countries(): array {
		$states = array();
		foreach ( State::paginate( self::active( 'name' ) )['rows'] as $state ) {
			$states[ (int) $state->get( 'id_country' ) ][] = array(
				'id'       => $state->id(),
				'name'     => StoreText::get( (string) $state->get( 'name' ) ),
				'iso_code' => (string) $state->get( 'iso_code' ),
			);
		}
		$ships = array_flip( $this->reader->shipping_country_ids() );
		$list  = array();
		foreach ( Country::paginate( self::active( 'name' ) )['rows'] as $country ) {
			$format = (string) $country->get( 'zip_code_format' );
			$list[] = array(
				'id'                          => $country->id(),
				'name'                        => StoreText::get( (string) $country->get( 'name' ) ),
				'iso_code'                    => (string) $country->get( 'iso_code' ),
				'call_prefix'                 => (int) $country->get( 'call_prefix' ),
				'shipping'                    => isset( $ships[ $country->id() ] ),
				'needs_state'                 => 1 === (int) $country->get( 'contains_states' ),
				'needs_postcode'              => 1 === (int) $country->get( 'need_zip_code' ),
				'postcode_format'             => $format,
				'postcode_pattern'            => self::postcode_pattern( $format, (string) $country->get( 'iso_code' ) ),
				'needs_identification_number' => 1 === (int) $country->get( 'need_identification_number' ),
				'states'                      => $states[ $country->id() ] ?? array(),
			);
		}

		return $list;
	}

	/**
	 * Search suggestions: a few products whose name, reference or summary contains the words.
	 *
	 * @param string $term Words.
	 * @return array<int,array<string,mixed>>
	 */
	public function suggest( string $term ): array {
		$rows = $this->reader->products( array( 'q' => $term ), $this->groups, 1, self::SUGGESTIONS, 'name:asc' )['rows'];

		return array_map(
			fn( array $card ): array => array(
				'id'    => $card['id'],
				'name'  => $card['name'],
				'slug'  => $card['slug'],
				'url'   => $card['url'],
				'image' => $card['image'],
				'price' => $card['price']['formatted'],
			),
			$this->cards( $rows )
		);
	}

	/**
	 * What a client needs before showing the store.
	 *
	 * @return array<string,mixed>
	 */
	public function config(): array {
		$default  = (int) $this->config->get( 'BS_CURRENCY_DEFAULT', '1' );
		$terms    = (int) $this->config->get( 'BS_CONDITIONS_CMS_ID', '0' );
		$on       = fn( string $name, string $fallback = '0' ): bool => '1' === $this->config->get( $name, $fallback );
		$shipping = array_flip( $this->reader->shipping_country_ids() );
		$wrapping = (float) str_replace( ',', '.', (string) $this->config->get( 'BS_GIFT_WRAPPING_PRICE', '0' ) );

		return array(
			'shop'        => array(
				'name' => (string) $this->config->get( 'BS_SHOP_NAME', (string) get_bloginfo( 'name' ) ),
				'url'  => $this->links->home(),
			),
			'currency'    => array(
				'default' => $default,
				'list'    => $this->currencies(),
			),
			'countries'   => array(
				'default'  => (int) $this->config->get( 'BS_COUNTRY_DEFAULT', '0' ),
				'shipping' => array_values( array_filter( array_map( static fn( array $c ): ?array => isset( $shipping[ $c['id'] ] ) ? array_intersect_key( $c, array_flip( array( 'id', 'iso_code', 'name' ) ) ) : null, $this->countries() ) ) ),
			),
			'prices'      => array(
				'shown'        => ! $on( 'BS_CATALOG_MODE' ),
				'tax_included' => $this->tax_included(),
				'tax_enabled'  => $on( 'BS_TAX', '1' ),
			),
			'checkout'    => array(
				'guest_enabled'    => $on( 'BS_GUEST_CHECKOUT_ENABLED' ),
				'flow'             => '1' === (string) $this->config->get( 'BS_ORDER_PROCESS_TYPE', '0' ) ? 'one_page' : 'five_steps',
				'terms_required'   => $on( 'BS_CONDITIONS', '1' ),
				'terms_url'        => $terms > 0 && 'publish' === get_post_status( $terms ) ? (string) get_permalink( $terms ) : '',
				'minimum_purchase' => max( 0.0, (float) str_replace( ',', '.', (string) $this->config->get( 'BS_PURCHASE_MINIMUM', '0' ) ) ),
				'gift_wrapping'    => $on( 'BS_GIFT_WRAPPING' ),
				'gift_price'       => $wrapping,
				'recyclable'       => $on( 'BS_RECYCLABLE_PACK' ),
				'b2b'              => $on( 'BS_B2B_ENABLE' ),
				'phone_required'   => $on( 'BS_ONE_PHONE_AT_LEAST', '1' ),
			),
			'features'    => array(
				'catalog_mode'     => $on( 'BS_CATALOG_MODE' ),
				'returns'          => $on( 'BS_ORDER_RETURN' ),
				'reorder'          => ! $on( 'BS_DISALLOW_HISTORY_REORDERING' ),
				'stock_management' => $on( 'BS_STOCK_MANAGEMENT', '1' ),
			),
			'image_sizes' => self::image_sizes(),
			'home'        => $this->home_category(),
		);
	}

	/**
	 * Cards of some products.
	 *
	 * @param Product[] $products Products.
	 * @return array<int,array<string,mixed>>
	 */
	private function cards( array $products ): array {
		$cards = $this->presenter->cards( $products );
		$out   = array();
		foreach ( array_values( $products ) as $index => $product ) {
			$out[] = $this->serializer->card(
				$cards[ $index ],
				array(
					'slug'         => (string) $product->get( 'link_rewrite' ),
					'regular'      => $this->raw_price( $product, (int) $product->get( 'cache_default_attribute' ) )['regular'],
					'tax_included' => $this->tax_included(),
				)
			);
		}

		return $out;
	}

	/**
	 * Raw price and regular price of a product or combination for the caller.
	 *
	 * @param Product $product Product.
	 * @param int     $ipa     Combination.
	 * @return array{amount:float,regular:float}
	 */
	private function raw_price( Product $product, int $ipa ): array {
		$result = $this->prices->price( $product->id(), $ipa );

		return array(
			'amount'  => $result->price(),
			'regular' => $this->tax_included() ? $result->without_reduction_incl : $result->without_reduction_excl,
		);
	}

	/**
	 * Whether the caller's group sees prices with tax.
	 */
	private function tax_included(): bool {
		return PriceContext::DISPLAY_TAX_EXCL !== $this->prices->default_context()->price_display_method;
	}

	/**
	 * Subcategories the caller may see, serialised and keyed by position in the list.
	 *
	 * @param int $id_parent Parent category.
	 * @return array<int,array<string,mixed>>
	 */
	private function visible_children( int $id_parent ): array {
		$out = array();
		foreach ( $this->catalog->children( $id_parent ) as $row ) {
			$id = (int) $row['id_category'];
			if ( $this->category_visible( $id ) ) {
				$out[] = $this->serializer->category( $row, $this->links->category( $id ), count( array_filter( $this->catalog->children( $id ), fn( array $child ): bool => $this->category_visible( (int) $child['id_category'] ) ) ) );
			}
		}

		return $out;
	}

	/**
	 * A brand or supplier for the API.
	 *
	 * @param string              $kind   manufacturer | supplier.
	 * @param array<string,mixed> $row    Row.
	 * @param bool                $detail With description.
	 * @return array<string,mixed>
	 */
	private function brand_row( string $kind, array $row, bool $detail ): array {
		$id = (int) $row[ 'id_' . $kind ];

		return $this->serializer->brand( $row, $kind, 'supplier' === $kind ? $this->links->supplier( $id ) : $this->links->manufacturer( $id ), $detail );
	}

	/**
	 * Enabled currencies.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function currencies(): array {
		$list = array();
		foreach ( Currency::paginate(
			array(
				'where'    => array(
					'active'  => 1,
					'deleted' => 0,
				),
				'per_page' => 200,
			)
		)['rows'] as $currency ) {
			$list[] = array(
				'id'        => $currency->id(),
				'iso_code'  => (string) $currency->get( 'iso_code' ),
				'sign'      => (string) $currency->get( 'sign' ),
				'name'      => (string) $currency->get( 'name' ),
				'precision' => 1 === (int) $currency->get( 'decimals' ) ? (int) $currency->get( 'decimal_places' ) : 0,
			);
		}

		return $list;
	}

	/**
	 * Registered image sizes with their dimensions.
	 *
	 * @return array<string,array{width:int,height:int,crop:bool}>
	 */
	private static function image_sizes(): array {
		$out = array();
		foreach ( wp_get_registered_image_subsizes() as $name => $size ) {
			if ( in_array( $name, self::IMAGE_SIZES, true ) ) {
				$out[ $name ] = array(
					'width'  => (int) $size['width'],
					'height' => (int) $size['height'],
					'crop'   => ! empty( $size['crop'] ),
				);
			}
		}
		$types = StoreImages::current()->sizes();
		foreach ( $types->names() as $name ) {
			$box                    = $types->box( $name ) ?? array( 0, 0 );
			$out[ 'type:' . $name ] = array(
				'width'  => $box[0],
				'height' => $box[1],
				'crop'   => false,
			);
		}

		return $out;
	}

	/**
	 * Regular expression of a thirty bees postcode format (N digit, L letter, C country iso code), '' for none.
	 *
	 * @param string $format   Format, e.g. "NNNNN" or "LNN NLL".
	 * @param string $iso_code Country iso code.
	 */
	public static function postcode_pattern( string $format, string $iso_code ): string {
		if ( '' === $format ) {
			return '';
		}

		return '^' . strtr(
			preg_quote( $format, '/' ),
			array(
				'N' => '[0-9]',
				'L' => '[a-zA-Z]',
				'C' => preg_quote( strtoupper( $iso_code ), '/' ),
			)
		) . '$';
	}

	/**
	 * Paging arguments for every enabled row of a reference table.
	 *
	 * @param string $orderby Column.
	 * @return array<string,mixed>
	 */
	private static function active( string $orderby ): array {
		return array(
			'where'    => array( 'active' => 1 ),
			'orderby'  => $orderby,
			// shortcut: reference tables (244 countries, ~300 states) fit one page; raise if a shop imports more.
			'per_page' => 5000,
		);
	}
}
