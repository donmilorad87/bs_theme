<?php
/**
 * Addresses of the store pages.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Product;

/**
 * Builds every storefront URL from the store base (BS_STORE_BASE_SLUG) and the URL patterns (BS_ROUTE_<route>_rule).
 * Other parts of the store get the shared instance with StoreLinks::current() and call product( $id ), category( $id ),
 * cart(), checkout(), … — never build a store URL by hand.
 */
final class StoreLinks {

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	private static ?self $current = null;

	/**
	 * Constructor.
	 *
	 * @param Configuration     $config   Store settings.
	 * @param ProductRepository $products Products.
	 * @param CatalogRepository $catalog  Categories, brands, suppliers.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly ProductRepository $products,
		private readonly CatalogRepository $catalog
	) {}

	/**
	 * The instance the storefront uses; built from the global database on first use when the storefront did not set one.
	 */
	public static function current(): self {
		if ( null === self::$current ) {
			global $wpdb;
			self::$current = new self( new Configuration( $wpdb ), new ProductRepository( $wpdb ), new CatalogRepository( $wpdb ) );
		}

		return self::$current;
	}

	/**
	 * Makes an instance the shared one (the storefront controller does, with the current shop's settings).
	 *
	 * @param self $links Instance.
	 */
	public static function set_current( self $links ): void {
		self::$current = $links;
	}

	/**
	 * Store base slug, e.g. "shop".
	 */
	public function base_slug(): string {
		$slug = (string) $this->config->get( 'BS_STORE_BASE_SLUG', 'shop' );

		return RouteRules::is_valid_slug( $slug ) ? $slug : 'shop';
	}

	/**
	 * Store home page in the current language, with a trailing slash: the theme's language home ("/en/" for a language
	 * other than the default one) followed by the store base.
	 */
	public function home(): string {
		$root = function_exists( 'bs_get_language_home_url' ) ? bs_get_language_home_url() : home_url( '/' );

		return trailingslashit( $root ) . $this->base_slug() . '/';
	}

	/**
	 * Site root of each enabled language of the theme (the default language has none of its own prefix); empty when the
	 * theme's languages are off or there is only one.
	 *
	 * @return array<string,string> Two-letter code => root URL with a trailing slash.
	 */
	public static function language_roots(): array {
		if ( ! function_exists( 'bs_is_multilingual' ) || ! bs_is_multilingual() ) {
			return array();
		}
		$manager = bs_get_language_manager();
		$default = (string) ( $manager->get_default()['iso2'] ?? '' );
		$roots   = array();
		foreach ( $manager->get_enabled() as $language ) {
			$iso = sanitize_key( (string) ( $language['iso2'] ?? '' ) );
			if ( '' !== $iso ) {
				$roots[ $iso ] = home_url( $iso === $default ? '/' : '/' . $iso . '/' );
			}
		}

		return $roots;
	}

	/**
	 * The same store address in every language: the current language's root is swapped for each other root.
	 *
	 * @param string               $url          Address in the current language.
	 * @param string               $current_root Root of the current language.
	 * @param array<string,string> $roots        Code => root (language_roots()).
	 * @return array<string,string> Code => address; empty when the address does not start with the current root.
	 */
	public static function alternates( string $url, string $current_root, array $roots ): array {
		if ( '' === $current_root || ! str_starts_with( $url, $current_root ) ) {
			return array();
		}
		$path = substr( $url, strlen( $current_root ) );

		return array_map( static fn( string $root ): string => $root . $path, $roots );
	}

	/**
	 * A REST request carries no language, so its links come out in the default one: moves an address of this site into
	 * the language of the page the request came from (its Referer). Other addresses are returned as they are.
	 *
	 * @param string               $url     Address built during the request.
	 * @param string               $referer Page the form was sent from, '' when unknown.
	 * @param array<string,string> $roots   Code => root (language_roots()).
	 */
	public static function in_language_of( string $url, string $referer, array $roots ): string {
		$root_of = static function ( string $address ) use ( $roots ): string {
			$best = '';
			foreach ( $roots as $root ) {
				if ( str_starts_with( $address, $root ) && strlen( $root ) > strlen( $best ) ) {
					$best = $root;
				}
			}
			return $best;
		};
		$from    = $root_of( $url );
		$to      = $root_of( $referer );

		return '' === $from || '' === $to || $from === $to ? $url : $to . substr( $url, strlen( $from ) );
	}

	/**
	 * A fixed page below the store base.
	 *
	 * @param string $path Path, e.g. "cart".
	 */
	public function page( string $path ): string {
		return $this->home() . trim( $path, '/' ) . '/';
	}

	/** Cart page. */
	public function cart(): string {
		return $this->page( 'cart' );
	}

	/** Checkout page. */
	public function checkout(): string {
		return $this->page( 'checkout' );
	}

	/**
	 * Checkout page, at a step of the five-step checkout.
	 *
	 * @param string $step CheckoutRules::STEP_*; '' for the start.
	 */
	public function checkout_step( string $step ): string {
		return '' === $step ? $this->checkout() : add_query_arg( 'step', rawurlencode( $step ), $this->checkout() );
	}

	/**
	 * Order confirmation page; without an order it is the bare page (which shows the "waiting for payment" text with status=pending).
	 *
	 * @param int    $id_order Order.
	 * @param string $key      The order's secure key.
	 */
	public function order_confirmation( int $id_order = 0, string $key = '' ): string {
		$url = $this->page( 'order-confirmation' );

		return $id_order > 0 ? add_query_arg(
			array(
				'id_order' => $id_order,
				'key'      => rawurlencode( $key ),
			),
			$url
		) : $url;
	}

	/** Guest order tracking page. */
	public function guest_tracking(): string {
		return $this->page( 'guest-tracking' );
	}

	/**
	 * My account, or one of its pages: a section of the theme's profile page when there is one (/profile/orders/12/),
	 * else the store's own pages (/shop/my-account/order/?id_order=12).
	 *
	 * @param string               $section '' (dashboard), orders, order, addresses, address, identity, returns, credit-slips, vouchers.
	 * @param array<string,scalar> $args    Query arguments, e.g. array( 'id_order' => 12 ).
	 */
	public function my_account( string $section = '', array $args = array() ): string {
		if ( '' !== self::profile_base() ) {
			[ $path, $args ] = AccountProfilePaths::to_profile( $section, $args );
			$url             = bs_profile_url( $path );
		} else {
			$url = $this->page( '' === $section ? 'my-account' : 'my-account/' . $section );
		}

		return array() === $args ? $url : add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args ) ), $url );
	}

	/**
	 * The theme's profile page in the current language when it can show the account ('' without the Blazing Sun
	 * theme, without a profile page, or with the theme's user accounts switched off).
	 */
	public static function profile_base(): string {
		if ( ! function_exists( 'bs_profile_url' ) || ( function_exists( 'bs_user_management_enabled' ) && ! bs_user_management_enabled() ) ) {
			return '';
		}

		return bs_profile_url();
	}

	/** New products page. */
	public function new_products(): string {
		return $this->page( 'new-products' );
	}

	/** Best sellers page. */
	public function best_sales(): string {
		return $this->page( 'best-sales' );
	}

	/** Our stores page (store locator). */
	public function stores(): string {
		return $this->page( 'stores' );
	}

	/** Prices drop page. */
	public function prices_drop(): string {
		return $this->page( 'prices-drop' );
	}

	/** Brands list. */
	public function manufacturers(): string {
		return $this->page( 'manufacturers' );
	}

	/** Suppliers list. */
	public function suppliers(): string {
		return $this->page( 'suppliers' );
	}

	/**
	 * Search results.
	 *
	 * @param string $term Words searched; '' for the empty search page.
	 */
	public function search( string $term = '' ): string {
		$url = $this->page( 'search' );

		return '' === $term ? $url : add_query_arg( 's', rawurlencode( $term ), $url );
	}

	/**
	 * Product page; '' when the product does not exist.
	 *
	 * @param int $id                   Product id.
	 * @param int $id_product_attribute Combination to show selected (0 = the default one).
	 */
	public function product( int $id, int $id_product_attribute = 0 ): string {
		$product = $this->products->find( $id );
		if ( null === $product ) {
			return '';
		}
		$url = self::url( $this->home(), $this->rule( 'product' ), $this->product_keywords( $product ) );

		// The product page script selects this combination.
		return $id_product_attribute > 0 ? $url . '#ipa=' . $id_product_attribute : $url;
	}

	/**
	 * Category page; the Home category is the store home. '' when the category does not exist.
	 *
	 * @param int $id Category id.
	 */
	public function category( int $id ): string {
		$row = $this->catalog->category( $id );
		if ( null === $row ) {
			return '';
		}
		if ( (int) $row['level_depth'] <= 1 ) {
			return $this->home();
		}
		$parents = $this->catalog->chain( (int) $row['id_parent'] );

		return self::url(
			$this->home(),
			$this->rule( 'category' ),
			array(
				'id'         => $id,
				'rewrite'    => (string) $row['link_rewrite'],
				'categories' => self::categories_path( $parents ),
			)
		);
	}

	/**
	 * Brand page; '' when it does not exist.
	 *
	 * @param int $id Manufacturer id.
	 */
	public function manufacturer( int $id ): string {
		return $this->brand( 'manufacturer', $id );
	}

	/**
	 * Supplier page; '' when it does not exist.
	 *
	 * @param int $id Supplier id.
	 */
	public function supplier( int $id ): string {
		return $this->brand( 'supplier', $id );
	}

	/**
	 * Absolute URL of a pattern filled with values: files (a dot in the last part) as they are, pages with a trailing slash.
	 *
	 * @param string              $base   Store home with a trailing slash.
	 * @param string              $rule   Pattern.
	 * @param array<string,mixed> $values Keyword => value.
	 */
	public static function url( string $base, string $rule, array $values ): string {
		$path = trim( RouteRules::build( $rule, $values ), '/' );
		if ( '' === $path ) {
			return $base;
		}

		return $base . ( str_contains( basename( $path ), '.' ) ? $path : $path . '/' );
	}

	/**
	 * Category path of a URL ("shoes/boots"): the friendly URLs of a chain of categories without Root and Home.
	 *
	 * @param array<int,array<string,mixed>> $chain Categories, top first.
	 */
	public static function categories_path( array $chain ): string {
		$parts = array();
		foreach ( $chain as $row ) {
			if ( (int) $row['level_depth'] > 1 ) {
				$parts[] = (string) $row['link_rewrite'];
			}
		}

		return implode( '/', $parts );
	}

	/**
	 * URL slug of a name (manufacturers and suppliers have no friendly-URL column).
	 *
	 * @param string $name Name.
	 */
	public static function slug( string $name ): string {
		return sanitize_title( $name );
	}

	/**
	 * Keywords of a product URL.
	 *
	 * @param Product $product Product.
	 * @return array<string,mixed>
	 */
	private function product_keywords( Product $product ): array {
		$chain        = $this->catalog->chain( (int) $product->get( 'id_category_default' ) );
		$category     = end( $chain );
		$manufacturer = $this->catalog->brand( 'manufacturer', (int) $product->get( 'id_manufacturer' ) );
		$supplier     = $this->catalog->brand( 'supplier', (int) $product->get( 'id_supplier' ) );

		return array(
			'id'           => $product->id(),
			'rewrite'      => (string) $product->get( 'link_rewrite' ),
			'ean13'        => (string) $product->get( 'ean13' ),
			'reference'    => sanitize_title( (string) $product->get( 'reference' ) ),
			'category'     => is_array( $category ) && (int) $category['level_depth'] > 1 ? (string) $category['link_rewrite'] : '',
			'categories'   => self::categories_path( $chain ),
			'manufacturer' => null === $manufacturer ? '' : self::slug( (string) $manufacturer['name'] ),
			'supplier'     => null === $supplier ? '' : self::slug( (string) $supplier['name'] ),
		);
	}

	/**
	 * Brand or supplier URL.
	 *
	 * @param string $kind manufacturer | supplier.
	 * @param int    $id   Id.
	 */
	private function brand( string $kind, int $id ): string {
		$row = $this->catalog->brand( $kind, $id );

		return null === $row ? '' : self::url(
			$this->home(),
			$this->rule( $kind ),
			array(
				'id'      => $id,
				'rewrite' => self::slug( (string) $row['name'] ),
			)
		);
	}

	/**
	 * URL pattern of a route; the seeded one when the setting is missing or broken.
	 *
	 * @param string $route Route.
	 */
	private function rule( string $route ): string {
		$rule = (string) $this->config->get( 'BS_ROUTE_' . $route . '_rule', '' );
		if ( RouteRules::is_valid( $route, $rule ) ) {
			return $rule;
		}

		return 'product' === $route ? '{categories:/}{rewrite}' : '{rewrite}';
	}

	/**
	 * Patterns of every route, as the router needs them.
	 *
	 * @return array<string,string>
	 */
	public function rules(): array {
		$rules = array();
		foreach ( StoreRouter::ORDER as $route ) {
			$rules[ $route ] = $this->rule( $route );
		}

		return $rules;
	}
}
