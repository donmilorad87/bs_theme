<?php
/**
 * Public store pages: URL rules, which page a request is, and printing it inside the theme's header and footer.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Store\Blocks\BlockRenderer;
use BlazingSun\Store\Model\Association;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Model\Store;
use BlazingSun\Store\Service\CatalogRepository;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductPage;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\Store\Service\OrderConversion;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\Store\Service\StoreLinks;
use BlazingSun\Store\Service\StorefrontPages;
use BlazingSun\Store\Service\StorePages;
use BlazingSun\Store\Service\StoreRouter;
use BlazingSun\Store\Service\StoreSitemap;
use WP_Query;
use wpdb;

/**
 * Two rewrite rules send everything below the store base (BS_STORE_BASE_SLUG) to this controller; the URL patterns
 * themselves are matched in PHP by Service\StoreRouter, so changing a pattern needs no rewrite flush. The rules are
 * rebuilt when the store base changes (check_rules) and dropped when the store is switched off (forget_rules).
 *
 * Catalogue pages are the same for every anonymous visitor, so the theme's static HTML cache may keep them; any other
 * store page (cart, and the checkout / account pages added later) sets DONOTCACHEPAGE, so it is never written to the
 * cache — and the nginx, .htaccess and advanced-cache.php serving paths only serve files that exist.
 */
final class StorefrontController {

	public const QUERY_VAR = 'bs_store_path';

	/** Most store addresses in one sitemap (the theme's own limit per sitemap file). */
	private const SITEMAP_LIMIT = 2000;

	/** Routes whose page is the same for every anonymous visitor. */
	private const CATALOGUE = array( 'home', 'category', 'product', 'manufacturer', 'manufacturers', 'supplier', 'suppliers', 'new_products', 'prices_drop', 'best_sales', 'stores', 'search' );

	/**
	 * View of the current request, null when it is not a store page (or a 404).
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $view = null;

	/**
	 * Prints store pages with the WordPress pages the owner built from store blocks.
	 *
	 * @var BlockRenderer|null
	 */
	private ?BlockRenderer $blocks = null;

	/**
	 * Constructor.
	 *
	 * @param Configuration     $config       Store settings.
	 * @param StoreLinks        $links        Store URLs.
	 * @param ProductRepository $products     Products.
	 * @param CatalogRepository $catalog      Categories, brands, suppliers.
	 * @param StorefrontPages   $pages        List pages.
	 * @param ProductPage       $product_page Product page.
	 * @param string            $plugin_file  Main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly StoreLinks $links,
		private readonly ProductRepository $products,
		private readonly CatalogRepository $catalog,
		private readonly StorefrontPages $pages,
		private readonly ProductPage $product_page,
		private readonly string $plugin_file
	) {}

	/**
	 * Builds the controller and its services for the current shop.
	 *
	 * @param wpdb          $db          WordPress database.
	 * @param Configuration $config      Settings of the current shop.
	 * @param ShopContext   $shop        Current shop.
	 * @param string        $plugin_file Main plugin file.
	 */
	public static function create( wpdb $db, Configuration $config, ShopContext $shop, string $plugin_file ): self {
		$products  = new ProductRepository( $db );
		$catalog   = new CatalogRepository( $db );
		$links     = new StoreLinks( $config, $products, $catalog );
		$prices    = new PriceService( $db, $config, $shop->shop_id() );
		$presenter = new ProductPresenter( $prices, new StockService( $db, $config, $shop ), $products, $links, $config );
		$pages     = new StorefrontPages( $config, $products, $catalog, $presenter, $links );
		StoreLinks::set_current( $links );

		$store         = new self( $config, $links, $products, $catalog, $pages, new ProductPage( $config, $products, $catalog, $presenter, $links, $pages, $prices ), $plugin_file );
		$store_pages   = StorePages::wordpress( $config );
		$store->blocks = new BlockRenderer( $store, $pages, $store_pages );
		BlockRenderer::set_current( $store->blocks );
		( new BlockController( $store_pages, $links, $plugin_file ) )->register();

		return $store;
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		require_once dirname( $this->plugin_file ) . '/src/functions-storefront.php';
		add_action( 'init', array( $this, 'add_rules' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'wp_loaded', array( $this, 'check_rules' ) );
		add_action( 'update_option_' . AdminController::OPTION_ENABLED, array( $this, 'forget_rules' ) );
		add_action( 'parse_query', array( $this, 'mark_query' ) );
		add_filter( 'posts_pre_query', array( $this, 'skip_posts' ), 10, 2 );
		add_filter( 'pre_handle_404', array( $this, 'skip_404' ) );
		add_filter( 'redirect_canonical', array( $this, 'skip_canonical_redirect' ) );
		add_action( 'template_redirect', array( $this, 'route' ), 1 );
		add_filter( 'template_include', array( $this, 'template' ), 99 );
		add_action( 'bs_store_content', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_filter( 'script_module_data_bs-store-public', array( $this, 'script_data' ) );
		add_shortcode( 'bs_store_cart', array( $this, 'mini_cart' ) );
		add_action( 'bs_header_actions', array( $this, 'header_mini_cart' ) );
		add_filter( 'bs_sitemap_types', array( $this, 'sitemap_type' ) );
		add_filter( 'bs_sitemap_urls', array( $this, 'sitemap_urls' ), 10, 3 );
		add_filter( 'wp_nav_menu_items', array( $this, 'footer_stores_link' ), 10, 2 );
		add_action( 'wp_footer', array( $this, 'order_confirmation_code' ), 99 );
		( new StorefrontSeoController( $this, '0' !== $this->config->get( 'BS_EMIT_SEO_FIELDS', '1' ) ) )->register();
	}

	/**
	 * View of the current request; null when it is not a store page.
	 *
	 * @return array<string,mixed>|null
	 */
	public function view(): ?array {
		return $this->view;
	}

	/**
	 * Rewrite rules: the store home and everything below it, also under the theme's language prefixes. Added on init
	 * before the theme's "/<language>/<post>" rule, which would otherwise take "/en/shop/".
	 */
	public function add_rules(): void {
		foreach ( $this->rewrite_rules() as $regex => $query ) {
			add_rewrite_rule( $regex, $query, 'top' );
		}
	}

	/**
	 * The store's rewrite rules for the current store base and languages.
	 *
	 * @return array<string,string>
	 */
	private function rewrite_rules(): array {
		return StoreRouter::rewrite_rules( $this->links->base_slug(), self::QUERY_VAR, array_keys( StoreLinks::language_roots() ) );
	}

	/**
	 * Adds the store path to the public query variables.
	 *
	 * @param string[] $vars Query variables.
	 * @return string[]
	 */
	public function query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Rebuilds the saved rewrite rules once when they lack one of the store's (store just enabled, store base or
	 * languages changed). Costs a few look-ups in an option WordPress has already loaded; never flushes on an ordinary request.
	 */
	public function check_rules(): void {
		$rules = get_option( 'rewrite_rules' );
		if ( is_array( $rules ) && array() !== array_diff_key( $this->rewrite_rules(), $rules ) ) {
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Store switched on or off: WordPress rebuilds the rules on the next request (without the store's when it is off).
	 */
	public function forget_rules(): void {
		delete_option( 'rewrite_rules' );
	}

	/**
	 * A store request is not the blog home: no posts listing, no 404 from WordPress.
	 *
	 * @param WP_Query $query Query being parsed.
	 */
	public function mark_query( WP_Query $query ): void {
		if ( $query->is_main_query() && '' !== (string) $query->get( self::QUERY_VAR ) ) {
			$query->is_home = false;
		}
	}

	/**
	 * Skips the posts query of a store request.
	 *
	 * @param array<int,mixed>|null $posts Posts, null to let WordPress query.
	 * @param WP_Query              $query Query.
	 * @return array<int,mixed>|null
	 */
	public function skip_posts( ?array $posts, WP_Query $query ): ?array {
		return $query->is_main_query() && '' !== (string) $query->get( self::QUERY_VAR ) ? array() : $posts;
	}

	/**
	 * The store decides its own 404s (in route()).
	 *
	 * @param bool $preempt Whether to skip WordPress' 404 handling.
	 */
	public function skip_404( bool $preempt ): bool {
		return $preempt || $this->is_store_request();
	}

	/**
	 * No WordPress canonical redirect on store URLs; route() redirects to the canonical store URL itself.
	 *
	 * @param string|false $url Redirect target.
	 * @return string|false
	 */
	public function skip_canonical_redirect( $url ) {
		return $this->is_store_request() ? false : $url;
	}

	/**
	 * Works out the page: maintenance, 404, product redirect, canonical redirect, or the view to print.
	 */
	public function route(): void {
		if ( ! $this->is_store_request() ) {
			return;
		}
		$this->limit_to_groups( $this->visitor_groups() );
		if ( ! $this->shop_open() ) {
			status_header( 503 );
			header( 'Retry-After: 3600' );
			$this->keep_out_of_cache();
			$this->view = $this->pages->maintenance();
			return;
		}
		/**
		 * Page shown to this visitor instead of the store (Geolocation: not available in your country); null = the store.
		 *
		 * @param array<string,mixed>|null $closed View with a 'status' key (HTTP status), or null.
		 */
		$closed = apply_filters( 'bs_store_closed_view', null );
		if ( is_array( $closed ) ) {
			status_header( (int) ( $closed['status'] ?? 403 ) );
			$this->keep_out_of_cache();
			$this->view = $closed;
			return;
		}
		$match = $this->router()->resolve( rawurldecode( (string) get_query_var( self::QUERY_VAR ) ) );
		$view  = null === $match ? null : $this->build( $match['route'], $match['id'] );
		if ( null === $view ) {
			$this->not_found();
			return;
		}
		$this->redirect_to_canonical( (string) $view['canonical'] );
		if ( ! in_array( $match['route'], self::CATALOGUE, true ) ) {
			$this->keep_out_of_cache();
		}
		$view['route'] = $match['route'];
		$this->view    = $view;
	}

	/**
	 * Wrapper template (theme header, the store page, theme footer) for store pages.
	 *
	 * @param string $template Template WordPress chose.
	 */
	public function template( string $template ): string {
		return null === $this->view ? $template : bs_store_template_path( 'store' );
	}

	/**
	 * Prints the page template of the current view (called by the wrapper template).
	 */
	public function render(): void {
		if ( null === $this->view ) {
			return;
		}
		if ( null !== $this->blocks && $this->blocks->print_page( $this->view ) ) {
			return;
		}
		if ( ! in_array( $this->view['template'], array( 'maintenance', 'restricted-country' ), true ) ) {
			bs_store_template_part( 'toolbar', $this->view );
		}
		bs_store_template_part( (string) $this->view['template'], $this->view );
	}

	/**
	 * Limits catalogue lists to the visitor's customer groups (store blocks on an ordinary page).
	 */
	public function limit_for_visitor(): void {
		$this->limit_to_groups( $this->visitor_groups() );
	}

	/**
	 * View the block editor previews store blocks with.
	 *
	 * @param string $need product | list.
	 * @param int    $id   Product (product) or category (list) chosen in the editor; 0 = newest product / store page.
	 * @return array<string,mixed>|null
	 */
	public function sample_view( string $need, int $id ): ?array {
		if ( 'list' === $need ) {
			return $id > 0 ? $this->pages->category( $id, 1, $this->pages->order( '' ) ) : $this->pages->home();
		}
		if ( 0 === $id ) {
			$newest = $this->products->listing( array( 'new_since' => '1970-01-01 00:00:00' ), 1, 1 )['rows'];
			$id     = array() === $newest ? 0 : $newest[0]->id();
		}
		$product = $this->products->find( $id );

		return null === $product || 1 !== (int) $product->get( 'active' ) ? null : $this->product_page->view( $product );
	}

	/**
	 * Styles and script of the store pages.
	 */
	public function assets(): void {
		// The mini-cart is in the site header on every page.
		$this->enqueue_cart_assets();
		if ( null !== $this->view ) {
			wp_enqueue_style( 'bs-store-public', plugins_url( 'assets/css/store-public.css', $this->plugin_file ), array(), $this->version( 'assets/css/store-public.css' ) );
		}
		$map = $this->view['map'] ?? null;
		if ( is_array( $map ) && array() !== $map['markers'] ) {
			wp_enqueue_script( 'bs-store-stores-map', plugins_url( 'assets/js/public/stores-map.js', $this->plugin_file ), array(), $this->version( 'assets/js/public/stores-map.js' ), true );
			// Google's loader calls window.bsStoreMap when it is ready; the theme's GDPR blocker holds it back until consent.
			wp_enqueue_script(
				'bs-store-google-maps',
				add_query_arg(
					array(
						'key'      => rawurlencode( (string) $map['key'] ),
						'callback' => 'bsStoreMap',
						'loading'  => 'async',
					),
					'https://maps.googleapis.com/maps/api/js'
				),
				array( 'bs-store-stores-map' ),
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google serves its current version.
				true
			);
		}
	}

	/**
	 * Action wp_footer: the shop's JavaScript for the order confirmation page (Preferences → Custom Code), with the
	 * order's values. Held back until consent to statistics cookies when the theme's GDPR mode is on.
	 */
	public function order_confirmation_code(): void {
		$vars = $this->view['conversion'] ?? null;
		if ( ! is_array( $vars ) ) {
			return;
		}
		$consent = class_exists( GdprSettings::class ) && GdprSettings::enabled();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- code saved only by users with unfiltered_html; the order values are JSON-encoded with tags escaped.
		echo OrderConversion::script( $vars, (string) $this->config->get( OrderConversion::SETTING, '' ), $consent );
	}

	/**
	 * Filter wp_nav_menu_items: a link to our stores at the end of the theme's footer menu (BS_STORES_DISPLAY_FOOTER).
	 *
	 * @param string $items Menu items HTML.
	 * @param object $args  wp_nav_menu() arguments.
	 */
	public function footer_stores_link( $items, $args ): string {
		$location = is_object( $args ) && isset( $args->theme_location ) ? (string) $args->theme_location : '';
		if ( ! str_starts_with( $location, 'footer-copyright-menu' ) || '1' !== $this->config->get( 'BS_STORES_DISPLAY_FOOTER', '1' ) || ! $this->has_stores() ) {
			return (string) $items;
		}

		return $items . '<li class="menu-item menu-item-bs-store-stores"><a href="' . esc_url( $this->links->stores() ) . '">' . esc_html__( 'Our stores', 'bs-store' ) . '</a></li>';
	}

	/**
	 * Filter bs_sitemap_types of the theme: the store gets its own sitemap (store-<language>.xml).
	 *
	 * @param mixed $types Types added so far.
	 * @return array<int,string>
	 */
	public function sitemap_type( $types ): array {
		$types   = is_array( $types ) ? $types : array();
		$types[] = StoreSitemap::TYPE;

		return $types;
	}

	/**
	 * Filter bs_sitemap_urls of the theme: what an anonymous visitor can open in the store, in one language.
	 *
	 * @param mixed  $urls Addresses so far.
	 * @param string $type Sitemap type.
	 * @param string $lang Two-letter language code ('' for a single-language site).
	 * @return mixed
	 */
	public function sitemap_urls( $urls, $type, $lang ) {
		if ( StoreSitemap::TYPE !== $type || '1' !== $this->config->get( 'BS_SHOP_ENABLE', '1' ) ) {
			return $urls;
		}
		$this->limit_to_groups( array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) ) );
		$extra = array_filter(
			array(
				'1' === $this->config->get( 'BS_STORES_DISPLAY_SITEMAP', '1' ) && $this->has_stores() ? $this->links->stores() : '',
				'1' === $this->config->get( 'BS_DISPLAY_BEST_SELLERS', '1' ) ? $this->links->best_sales() : '',
			)
		);
		$list  = ( new StoreSitemap( $this->links, $this->products, $this->catalog ) )->urls( self::SITEMAP_LIMIT, $this->brands_shown(), $extra );
		$roots = StoreLinks::language_roots();
		$from  = trailingslashit( bs_get_language_home_url() );

		return isset( $roots[ $lang ] ) ? StoreSitemap::localize( $list, $from, $roots[ $lang ] ) : $list;
	}

	/**
	 * Action bs_header_actions of the theme: the mini-cart in the site header (count filled in by the store script).
	 */
	public function header_mini_cart(): void {
		bs_store_template_part( 'mini-cart', array( 'cart' => $this->links->cart() ) );
	}

	/**
	 * Body classes of store pages.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( array $classes ): array {
		if ( null !== $this->view ) {
			$classes[] = 'bs-store-page';
			$classes[] = 'bs-store-page--' . sanitize_html_class( (string) $this->view['template'] );
		}

		return $classes;
	}

	/**
	 * Settings the store script reads (printed by WordPress as JSON next to the module).
	 *
	 * @param array<string,mixed> $data Data.
	 * @return array<string,mixed>
	 */
	public function script_data( array $data ): array {
		return $data + array(
			'api'      => esc_url_raw( rest_url( 'bs-store-front/v1/' ) ),
			// Same for every anonymous visitor (user 0), so cached pages may carry it; logged-in pages are never cached.
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'cart'     => $this->links->cart(),
			'checkout' => $this->links->checkout(),
			// Preferences → Products → after "Add to cart": stay on the page, or go to the cart (BS_CART_REDIRECT).
			'goToCart' => '1' === $this->config->get( 'BS_CART_REDIRECT', '1' ),
			// Preferences → Search: suggestions while typing, instant results (same for every visitor).
			'search'   => array(
				'ajax'      => '1' === $this->config->get( 'BS_SEARCH_AJAX', '1' ),
				'instant'   => '1' === $this->config->get( 'BS_INSTANT_SEARCH', '0' ),
				'minLength' => max( 1, (int) $this->config->get( 'BS_SEARCH_MINWORDLEN', '3' ) ),
			),
			'i18n'     => array(
				'suggestions'   => __( 'Matching products', 'bs-store' ),
				'noSuggestions' => __( 'No products match these words.', 'bs-store' ),
				'added'         => __( 'Added to your cart.', 'bs-store' ),
				'updated'       => __( 'Your cart was updated.', 'bs-store' ),
				'removed'       => __( 'Removed from your cart.', 'bs-store' ),
				'failed'        => __( 'That did not work. Please try again.', 'bs-store' ),
				'empty'         => __( 'Your cart is empty.', 'bs-store' ),
				/* translators: %d: number of items in the cart. */
				'countOne'      => __( 'Cart, %d item', 'bs-store' ),
				/* translators: %d: number of items in the cart. */
				'countMany'     => __( 'Cart, %d items', 'bs-store' ),
				'remove'        => __( 'Remove', 'bs-store' ),
				/* translators: %s: product name. */
				'removeItem'    => __( 'Remove %s from the cart', 'bs-store' ),
				/* translators: %s: product name. */
				'quantityOf'    => __( 'Quantity of %s', 'bs-store' ),
				'decrease'      => __( 'One less', 'bs-store' ),
				'increase'      => __( 'One more', 'bs-store' ),
				'unavailable'   => __( 'This combination is not available.', 'bs-store' ),
				'noCarrier'     => __( 'No delivery method is available for this cart yet.', 'bs-store' ),
			),
		);
	}

	/**
	 * [bs_store_cart] — the mini-cart (link to the cart with the number of items), for menus, widgets and headers.
	 */
	public function mini_cart(): string {
		$this->enqueue_cart_assets();
		ob_start();
		bs_store_template_part( 'mini-cart', array( 'cart' => $this->links->cart() ) );

		return (string) ob_get_clean();
	}

	/**
	 * Mini-cart style and the store script (they fill the count from the cart API).
	 */
	public function enqueue_cart_assets(): void {
		wp_enqueue_style( 'bs-store-mini-cart', plugins_url( 'assets/css/store-mini-cart.css', $this->plugin_file ), array(), $this->version( 'assets/css/store-mini-cart.css' ) );
		$deps  = array();
		$files = glob( dirname( $this->plugin_file ) . '/assets/js/public/classes/*.js' );
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$path = 'assets/js/public/classes/' . basename( $file );
			$url  = plugins_url( $path, $this->plugin_file );
			// The id is the file's own address, so WordPress' import map sends the relative imports of bootstrap.js
			// (which carry no version) to the versioned URL; "dynamic" keeps them out of the modulepreload links.
			wp_register_script_module( $url, $url, array(), $this->version( $path ) );
			$deps[] = array(
				'id'     => $url,
				'import' => 'dynamic',
			);
		}
		wp_enqueue_script_module( 'bs-store-public', plugins_url( 'assets/js/public/bootstrap.js', $this->plugin_file ), $deps, $this->version( 'assets/js/public/bootstrap.js' ) );
	}

	/**
	 * View of a matched route; null when the page does not exist (or the request was redirected).
	 *
	 * @param string $route Route.
	 * @param int    $id    Id of the product, category, brand or supplier.
	 * @return array<string,mixed>|null
	 */
	private function build( string $route, int $id ): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- page number, sort order and search words only choose what is shown.
		$page  = isset( $_GET['pg'] ) ? max( 1, absint( wp_unslash( $_GET['pg'] ) ) ) : 1;
		$order = $this->pages->order( isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '' );
		$term  = isset( $_GET['s'] ) ? mb_substr( trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ), 0, 128 ) : '';
		// phpcs:enable

		return match ( $route ) {
			'home'                                  => $this->pages->home(),
			'category'                              => $this->pages->category( $id, $page, $order ),
			'product'                               => $this->product( $id ),
			'manufacturers', 'suppliers'            => $this->brands_shown() ? $this->pages->brands( 'suppliers' === $route ? 'supplier' : 'manufacturer' ) : null,
			'manufacturer', 'supplier'              => $this->brands_shown() ? $this->pages->brand( $route, $id, $page, $order ) : null,
			'new_products', 'prices_drop', 'search' => $this->pages->listing( $route, $page, $order, $term ),
			'best_sales'                            => '1' === $this->config->get( 'BS_DISPLAY_BEST_SELLERS', '1' ) ? $this->pages->listing( $route, $page, $order ) : null,
			'stores'                                => $this->pages->stores(),
			'cart'                                  => $this->pages->cart(),
			default                                 => $this->extra_page( $route ),
		};
	}

	/**
	 * Product view; a disabled product follows its redirect setting (301 / 302 to another product) or is a 404.
	 *
	 * @param int $id Product id.
	 * @return array<string,mixed>|null
	 */
	private function product( int $id ): ?array {
		$product = $this->products->find( $id );
		if ( null === $product || ! $this->products->visible( $id ) ) {
			return null;
		}
		if ( 1 !== (int) $product->get( 'active' ) ) {
			$this->follow_redirect( $product );
			return null;
		}

		return $this->product_page->view( $product );
	}

	/**
	 * Sends a disabled product's visitors to the product chosen in its settings.
	 *
	 * @param Product $product Disabled product.
	 */
	private function follow_redirect( Product $product ): void {
		$type   = (string) $product->get( 'redirect_type' );
		$target = $this->products->find( (int) $product->get( 'id_product_redirected' ) );
		if ( ! in_array( $type, array( '301', '302' ), true ) || null === $target || 1 !== (int) $target->get( 'active' ) ) {
			return;
		}
		wp_safe_redirect( $this->links->product( $target->id() ), (int) $type );
		exit;
	}

	/**
	 * A fixed page added by another part of the store (filter bs_store_pages): it supplies its view through the
	 * bs_store_page_view filter, or the page is a 404.
	 *
	 * @param string $route Route.
	 * @return array<string,mixed>|null
	 */
	private function extra_page( string $route ): ?array {
		/**
		 * View of a store page added with the bs_store_pages filter.
		 *
		 * @param array<string,mixed>|null $view  Null when the page has nothing to show. Keys: see StorefrontPages.
		 * @param string                   $route Route.
		 */
		$view = apply_filters( 'bs_store_page_view', null, $route );

		return is_array( $view ) && isset( $view['template'], $view['canonical'] ) ? $view : null;
	}

	/**
	 * Router for the current settings.
	 */
	private function router(): StoreRouter {
		$by_id   = static fn( array $vars ): int => isset( $vars['id'] ) && '' !== $vars['id'] ? (int) $vars['id'] : 0;
		$lookups = array(
			'category'     => function ( array $vars ) use ( $by_id ): int {
				$id = $by_id( $vars );
				return $id > 0 ? ( null === $this->catalog->category( $id ) || ! $this->catalog->visible( $id ) ? 0 : $id ) : $this->catalog->category_id_by_rewrite( (string) ( $vars['rewrite'] ?? '' ) );
			},
			'product'      => function ( array $vars ) use ( $by_id ): int {
				$id = $by_id( $vars );
				return $id > 0 ? ( null === $this->products->find( $id ) ? 0 : $id ) : $this->products->id_by_rewrite( (string) ( $vars['rewrite'] ?? '' ) );
			},
			'manufacturer' => fn( array $vars ): int => $this->brand_lookup( 'manufacturer', $vars, $by_id( $vars ) ),
			'supplier'     => fn( array $vars ): int => $this->brand_lookup( 'supplier', $vars, $by_id( $vars ) ),
		);
		/**
		 * More fixed store pages (path below the store base => route), e.g. array( 'checkout' => 'checkout' ).
		 * Pages added here are never kept in the static HTML cache.
		 *
		 * @param array<string,string> $pages Pages.
		 */
		$extra = (array) apply_filters( 'bs_store_pages', array() );

		return new StoreRouter( $this->links->rules(), $lookups, $extra );
	}

	/**
	 * Limits categories and product lists to what these customer groups may see.
	 *
	 * @param int[] $groups Customer group ids.
	 */
	private function limit_to_groups( array $groups ): void {
		$this->catalog->limit_to_groups( $groups );
		$this->products->limit_to_groups( $groups );
	}

	/**
	 * Customer groups of the visitor: a signed-in customer's groups, else the visitors' group (BS_UNIDENTIFIED_GROUP),
	 * so catalogue pages stay the same for every anonymous visitor (static HTML cache).
	 *
	 * @return int[]
	 */
	private function visitor_groups(): array {
		$customer = is_user_logged_in() ? Customer::find_by_user( get_current_user_id() ) : null;
		$groups   = null === $customer ? array() : Association::ids( 'customer_group', 'id_customer', $customer->id(), 'id_group' );
		if ( null !== $customer && array() === $groups ) {
			$groups = array( (int) $customer->get( 'id_default_group' ) );
		}

		return array() === $groups ? array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) ) : $groups;
	}

	/**
	 * Id of a brand or supplier named by a URL.
	 *
	 * @param string               $kind manufacturer | supplier.
	 * @param array<string,string> $vars URL keywords.
	 * @param int                  $id   Id from the URL, 0 when the pattern has none.
	 */
	private function brand_lookup( string $kind, array $vars, int $id ): int {
		if ( $id > 0 ) {
			return null === $this->catalog->brand( $kind, $id ) ? 0 : $id;
		}

		return $this->catalog->brand_id_by_slug( $kind, (string) ( $vars['rewrite'] ?? '' ) );
	}

	/**
	 * Redirects to the canonical address when the request used another path to the same page, keeping the query.
	 *
	 * @param string $canonical Canonical URL of the page.
	 */
	private function redirect_to_canonical( string $canonical ): void {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$want = (string) wp_parse_url( $canonical, PHP_URL_PATH );
		// BS_CANONICAL_REDIRECT: 0 = no redirect, 1 = 302 (while setting up), 2 = 301 (live shop).
		$mode   = (int) $this->config->get( 'BS_CANONICAL_REDIRECT', '1' );
		$status = 2 === $mode ? 301 : 302;
		if ( 0 === $mode || '' === $canonical || '' === $path || rawurldecode( $path ) === rawurldecode( $want ) ) {
			return;
		}
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		wp_safe_redirect( strtok( $canonical, '?#' ) . ( '' === $query ? '' : '?' . $query ), $status );
		exit;
	}

	/**
	 * Whether the shop is open to this visitor: open, or an administrator, or an address listed in BS_MAINTENANCE_IP.
	 */
	private function shop_open(): bool {
		if ( '0' !== $this->config->get( 'BS_SHOP_ENABLE', '1' ) || current_user_can( AdminController::CAPABILITY ) ) {
			return true;
		}
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$allowed = array_filter( array_map( 'trim', explode( ',', (string) $this->config->get( 'BS_MAINTENANCE_IP', '' ) ) ) );

		return '' !== $ip && in_array( $ip, $allowed, true );
	}

	/**
	 * Marks the response as personal: not written to the static HTML cache, not kept by browsers or proxies.
	 */
	private function keep_out_of_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page-cache convention the theme's static cache reads.
		}
		nocache_headers();
	}

	/**
	 * Whether brand and supplier pages are shown (BS_DISPLAY_SUPPLIERS).
	 */
	private function brands_shown(): bool {
		return '0' !== $this->config->get( 'BS_DISPLAY_SUPPLIERS', '1' );
	}

	/**
	 * Whether at least one store is enabled (the stores page exists).
	 */
	private function has_stores(): bool {
		return Store::paginate(
			array(
				'where'    => array( 'active' => 1 ),
				'per_page' => 1,
			)
		)['total'] > 0;
	}

	/**
	 * Lets the theme print its 404 page.
	 */
	private function not_found(): void {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Whether this request is below the store base.
	 */
	private function is_store_request(): bool {
		return '' !== (string) get_query_var( self::QUERY_VAR );
	}

	/**
	 * Version of an asset URL: the file's change time, so browsers fetch a changed file at once.
	 *
	 * @param string $path File below the plugin folder.
	 */
	private function version( string $path ): string {
		$time = filemtime( dirname( $this->plugin_file ) . '/' . $path );

		return false === $time ? '0' : (string) $time;
	}
}
