<?php
/**
 * Read routes of the headless store API (namespace bs-store-front/v1): config, catalogue, countries, suggestions.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller\Api;

use BlazingSun\Cache\Attributes\CacheableResponse;
use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Service\Api\ApiPolicy;
use BlazingSun\Store\Service\Api\ApiSerializer;
use BlazingSun\Store\Service\Api\CatalogApi;
use BlazingSun\Store\Service\Api\CatalogReader;
use BlazingSun\Store\Service\CatalogRepository;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceService;
use BlazingSun\Store\Service\ProductPage;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\Store\Service\ProductRepository;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use BlazingSun\Store\Service\StorefrontPages;
use BlazingSun\Store\Service\StoreLinks;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use wpdb;

/**
 * Registered only while BS_API_HEADLESS is on. Every route is GET, answers JSON and documents its arguments in the
 * route index (GET /wp-json/bs-store-front/v1). Lists send X-WP-Total and X-WP-TotalPages.
 *
 * Cache: the theme's REST cache (#[CacheableResponse], BlazingSun\RestApi\CacheMiddleware) keeps answers for five
 * minutes, per route, arguments, language and caller ("_bs_store_ctx": "anon" for every visitor, the user id for a
 * signed-in customer, whose prices and groups may differ). The group is cleared when the catalogue changes.
 */
final class CatalogApiController {

	/** Cache group of these routes. */
	public const CACHE_GROUP = 'bs_store_api';

	/** Request argument the cache varies on (set by context()). */
	private const CONTEXT_ARG = '_bs_store_ctx';

	/** The same for the list filters (the theme's cache key turns an array argument into the word "Array"). */
	private const LISTS_ARG = '_bs_store_lists';

	/**
	 * Catalogue service of this request, built after the caller is known.
	 *
	 * @var CatalogApi|null
	 */
	private ?CatalogApi $api = null;

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database.
	 * @param Configuration $config Store settings of the current shop.
	 * @param ShopContext   $shop   Current shop.
	 * @param ApiAccess     $access Caller checks.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config,
		private readonly ShopContext $shop,
		private readonly ApiAccess $access
	) {}

	/**
	 * Hooks into WordPress (nothing while the API is off).
	 */
	public function register(): void {
		if ( ! $this->access->headless() ) {
			return;
		}
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		// Before the theme's CacheMiddleware (priority 10) builds its cache key.
		add_filter( 'rest_pre_dispatch', array( $this, 'context' ), 5, 3 );
		add_action( 'bs_store_catalog_changed', array( $this, 'flush' ) );
		add_action( 'admin_init', array( $this, 'flush_after_admin_save' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$id    = '(?P<id>[1-9][0-9]{0,9})';
		$paged = self::paging_args();
		$this->route( '/config', 'config', array() );
		$this->route(
			'/categories',
			'categories',
			array(
				'parent' => self::int_arg( __( 'Parent category; 0 = the top of the catalogue (Home).', 'bs-store' ), 0 ),
				'tree'   => self::bool_arg( __( 'Return the whole tree below the parent, each category with "children".', 'bs-store' ) ),
			)
		);
		$this->route( '/categories/' . $id, 'category', array() );
		$this->route( '/products', 'products', $paged + self::product_filters() );
		$this->route( '/products/' . $id, 'product', array() );
		$this->route( '/products/slug/(?P<slug>[a-z0-9-]{1,128})', 'product_by_slug', array() );
		$this->route( '/manufacturers', 'manufacturers', $paged );
		$this->route( '/manufacturers/' . $id, 'manufacturer', array() );
		$this->route( '/suppliers', 'suppliers', $paged );
		$this->route( '/suppliers/' . $id, 'supplier', array() );
		$this->route( '/countries', 'countries', array() );
		$this->route(
			'/search/suggest',
			'suggest',
			array(
				'q' => array(
					'description' => __( 'Words typed (at least two characters).', 'bs-store' ),
					'type'        => 'string',
					'required'    => true,
					'minLength'   => 2,
					'maxLength'   => 128,
				),
			),
			array( $this->access, 'can_search' )
		);
	}

	/**
	 * GET /config.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', self::CONTEXT_ARG ) )]
	public function config( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->api( $request )->config() + array( 'languages' => self::languages() ) );
	}

	/**
	 * GET /categories.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'parent', 'tree', self::CONTEXT_ARG ) )]
	public function categories( WP_REST_Request $request ) {
		$api    = $this->api( $request );
		$parent = (int) $request['parent'] > 0 ? (int) $request['parent'] : $api->home_category();
		if ( ! $api->category_visible( $parent ) ) {
			return self::not_found();
		}

		return new WP_REST_Response( $api->categories( $parent, (bool) $request['tree'] ) );
	}

	/**
	 * GET /categories/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'id', self::CONTEXT_ARG ) )]
	public function category( WP_REST_Request $request ) {
		$found = $this->api( $request )->category( (int) $request['id'] );

		return null === $found ? self::not_found() : new WP_REST_Response( $found );
	}

	/**
	 * GET /products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'page', 'per_page', 'category', 'manufacturer', 'supplier', 'q', 'on_sale', 'new', 'price_min', 'price_max', self::LISTS_ARG, 'sort', self::CONTEXT_ARG ) )]
	public function products( WP_REST_Request $request ) {
		$api      = $this->api( $request );
		$category = (int) $request['category'];
		if ( $category > 0 && ! $api->category_visible( $category ) ) {
			return self::not_found();
		}
		list( $page, $per_page ) = ApiPolicy::paging( (int) $request['page'], (int) $request['per_page'] );
		$result                  = $api->products( $this->filter( $request ), $page, $per_page, (string) $request['sort'] );

		return self::paged( $result['items'], $result['total'], $per_page );
	}

	/**
	 * GET /products/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'id', self::CONTEXT_ARG ) )]
	public function product( WP_REST_Request $request ) {
		$found = $this->api( $request )->product( (int) $request['id'] );

		return null === $found ? self::not_found() : new WP_REST_Response( $found );
	}

	/**
	 * GET /products/slug/<slug>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'slug', self::CONTEXT_ARG ) )]
	public function product_by_slug( WP_REST_Request $request ) {
		$api   = $this->api( $request );
		$found = $api->product( $api->product_id_by_slug( sanitize_title( (string) $request['slug'] ) ) );

		return null === $found ? self::not_found() : new WP_REST_Response( $found );
	}

	/**
	 * GET /manufacturers.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'page', 'per_page', self::CONTEXT_ARG ) )]
	public function manufacturers( WP_REST_Request $request ): WP_REST_Response {
		return $this->brands( $request, 'manufacturer' );
	}

	/**
	 * GET /manufacturers/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'id', self::CONTEXT_ARG ) )]
	public function manufacturer( WP_REST_Request $request ) {
		$found = $this->api( $request )->brand( 'manufacturer', (int) $request['id'] );

		return null === $found ? self::not_found() : new WP_REST_Response( $found );
	}

	/**
	 * GET /suppliers.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'page', 'per_page', self::CONTEXT_ARG ) )]
	public function suppliers( WP_REST_Request $request ): WP_REST_Response {
		return $this->brands( $request, 'supplier' );
	}

	/**
	 * GET /suppliers/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang', 'id', self::CONTEXT_ARG ) )]
	public function supplier( WP_REST_Request $request ) {
		$found = $this->api( $request )->brand( 'supplier', (int) $request['id'] );

		return null === $found ? self::not_found() : new WP_REST_Response( $found );
	}

	/**
	 * GET /countries.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	#[CacheableResponse( ttl: 300, group: self::CACHE_GROUP, vary: array( 'lang' ) )]
	public function countries( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->api( $request )->countries() );
	}

	/**
	 * GET /search/suggest (not cached: rate limited per caller).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function suggest( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( $this->api( $request )->suggest( sanitize_text_field( (string) $request['q'] ) ) );
	}

	/**
	 * Filter rest_pre_dispatch (priority 5): signs a bearer caller in and names the price context the cache varies on.
	 * An invalid token is left for the permission check to refuse.
	 *
	 * @param mixed $result  Response so far.
	 * @param mixed $server  Server.
	 * @param mixed $request Request.
	 * @return mixed
	 */
	public function context( $result, $server, $request ) {
		unset( $server );
		if ( null === $result && $request instanceof WP_REST_Request && 'GET' === $request->get_method() && str_starts_with( ltrim( $request->get_route(), '/' ), CartController::API_NAMESPACE . '/' ) ) {
			$this->access->authenticate( $request );
			$user = get_current_user_id();
			$request->set_param( self::CONTEXT_ARG, $user > 0 ? 'user:' . $user : 'anon' );
			$request->set_param( self::LISTS_ARG, (string) wp_json_encode( array( $request->get_param( 'features' ), $request->get_param( 'attributes' ) ) ) );
		}

		return $result;
	}

	/**
	 * Clears the cached answers.
	 */
	public function flush(): void {
		if ( function_exists( 'wp_cache_flush_group' ) && ! wp_cache_flush_group( self::CACHE_GROUP ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- stale prices must leave a trace.
			error_log( '[bs-store] The store API cache could not be cleared.' );
		}
	}

	/**
	 * A store screen saves through admin-post.php (bs_store_* actions): its change may alter what the API shows.
	 */
	public function flush_after_admin_save(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the action name; the handler checks its own nonce.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( str_starts_with( $action, 'bs_store_' ) && 'post' === $method ) {
			add_action( 'shutdown', array( $this, 'flush' ) );
		}
	}

	/**
	 * Catalogue service for the caller (after the permission check signed a bearer caller in), in the asked language.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	private function api( WP_REST_Request $request ): CatalogApi {
		$lang = (string) $request['lang'];
		if ( '' !== $lang ) {
			// The theme reads the language of a request from this query variable (bs_get_current_language()).
			set_query_var( 'bs_lang', $lang );
		}
		if ( null === $this->api ) {
			$products  = new ProductRepository( $this->db );
			$catalog   = new CatalogRepository( $this->db );
			$links     = StoreLinks::current();
			$prices    = new PriceService( $this->db, $this->config, $this->shop->shop_id() );
			$presenter = new ProductPresenter( $prices, new StockService( $this->db, $this->config, $this->shop ), $products, $links, $this->config );
			$page      = new ProductPage( $this->config, $products, $catalog, $presenter, $links, new StorefrontPages( $this->config, $products, $catalog, $presenter, $links ), $prices );
			$reader    = new CatalogReader( $this->db );
			$this->api = new CatalogApi( $this->config, $catalog, $products, $presenter, $page, $prices, $links, $reader, new ApiSerializer( CatalogApi::image( ... ) ), $this->groups( $reader ) );
		}

		return $this->api;
	}

	/**
	 * Groups of the caller: a signed-in customer's groups, else the visitors' group.
	 *
	 * @param CatalogReader $reader Reader.
	 * @return int[]
	 */
	private function groups( CatalogReader $reader ): array {
		$user     = get_current_user_id();
		$customer = $user > 0 ? Customer::find_by_user( $user ) : null;
		$groups   = null === $customer ? array() : $reader->customer_groups( $customer->id() );
		if ( null !== $customer ) {
			$groups[] = (int) $customer->get( 'id_default_group' );
		}

		return array() !== $groups ? array_values( array_unique( $groups ) ) : array( (int) $this->config->get( 'BS_UNIDENTIFIED_GROUP', '1' ) );
	}

	/**
	 * Product filter from the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array<string,mixed>
	 */
	private function filter( WP_REST_Request $request ): array {
		$now    = current_time( 'mysql' );
		$filter = array(
			'category'     => (int) $request['category'],
			'manufacturer' => (int) $request['manufacturer'],
			'supplier'     => (int) $request['supplier'],
			'q'            => sanitize_text_field( (string) $request['q'] ),
			'on_sale'      => $request['on_sale'] ? $now : '',
			'new_since'    => $request['new'] ? gmdate( 'Y-m-d H:i:s', (int) strtotime( $now ) - max( 0, (int) $this->config->get( 'BS_NB_DAYS_NEW_PRODUCT', '20' ) ) * DAY_IN_SECONDS ) : '',
			'features'     => array_map( 'absint', (array) $request['features'] ),
			'attributes'   => array_map( 'absint', (array) $request['attributes'] ),
		);
		foreach ( array( 'price_min', 'price_max' ) as $bound ) {
			if ( null !== $request[ $bound ] ) {
				$filter[ $bound ] = (float) $request[ $bound ];
			}
		}

		return $filter;
	}

	/**
	 * A page of manufacturers or suppliers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $kind    manufacturer | supplier.
	 */
	private function brands( WP_REST_Request $request, string $kind ): WP_REST_Response {
		list( $page, $per_page ) = ApiPolicy::paging( (int) $request['page'], (int) $request['per_page'] );
		$result                  = $this->api( $request )->brands( $kind, $page, $per_page );

		return self::paged( $result['items'], $result['total'], $per_page );
	}

	/**
	 * A list response with the paging headers.
	 *
	 * @param array<int,mixed> $items    Items.
	 * @param int              $total    Rows in all pages.
	 * @param int              $per_page Page size.
	 */
	public static function paged( array $items, int $total, int $per_page ): WP_REST_Response {
		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) ApiPolicy::total_pages( $total, $per_page ) );

		return $response;
	}

	/**
	 * The 404 of a hidden or missing row.
	 */
	public static function not_found(): WP_Error {
		return new WP_Error( 'bs_store_not_found', __( 'This page cannot be found.', 'bs-store' ), array( 'status' => 404 ) );
	}

	/**
	 * Registers one GET route with the language argument.
	 *
	 * @param string                           $path       Path.
	 * @param string                           $callback   Method of this class.
	 * @param array<string,array<string,mixed>> $args       Arguments.
	 * @param callable|null                    $permission Permission callback; null = ApiAccess::can_read.
	 */
	private function route( string $path, string $callback, array $args, ?callable $permission = null ): void {
		register_rest_route(
			CartController::API_NAMESPACE,
			$path,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, $callback ),
				'permission_callback' => $permission ?? array( $this->access, 'can_read' ),
				'args'                => $args + array( 'lang' => self::lang_arg() ),
			)
		);
	}

	/**
	 * page and per_page.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function paging_args(): array {
		return array(
			'page'     => array(
				'description' => __( 'Page number.', 'bs-store' ),
				'type'        => 'integer',
				'default'     => 1,
				'minimum'     => 1,
			),
			'per_page' => array(
				'description' => __( 'Rows per page.', 'bs-store' ),
				'type'        => 'integer',
				'default'     => 20,
				'minimum'     => 1,
				'maximum'     => ApiPolicy::MAX_PER_PAGE,
			),
		);
	}

	/**
	 * Filters of GET /products.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function product_filters(): array {
		$ids = array(
			'type'     => 'array',
			'items'    => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'maxItems' => CatalogReader::MAX_VALUES,
			'default'  => array(),
		);

		return array(
			'category'     => self::int_arg( __( 'Only products of this category.', 'bs-store' ), 0 ),
			'manufacturer' => self::int_arg( __( 'Only products of this brand.', 'bs-store' ), 0 ),
			'supplier'     => self::int_arg( __( 'Only products of this supplier.', 'bs-store' ), 0 ),
			'q'            => array(
				'description' => __( 'Words in the name, reference or summary.', 'bs-store' ),
				'type'        => 'string',
				'default'     => '',
				'maxLength'   => 128,
			),
			'on_sale'      => self::bool_arg( __( 'Only products on sale or with a running discount.', 'bs-store' ) ),
			'new'          => self::bool_arg( __( 'Only products added in the last days the shop counts as new.', 'bs-store' ) ),
			'price_min'    => self::price_arg( __( 'Lowest base price (before tax and discounts).', 'bs-store' ) ),
			'price_max'    => self::price_arg( __( 'Highest base price (before tax and discounts).', 'bs-store' ) ),
			'features'     => array( 'description' => __( 'Feature value ids; a product must have all of them.', 'bs-store' ) ) + $ids,
			'attributes'   => array( 'description' => __( 'Attribute ids (e.g. a colour); a product must have a combination with each.', 'bs-store' ) ) + $ids,
			'sort'         => array(
				'description' => __( 'Order of the list.', 'bs-store' ),
				'type'        => 'string',
				'default'     => 'position',
				'enum'        => array_keys( CatalogReader::SORTS ),
			),
		);
	}

	/**
	 * Language argument: the theme's enabled languages when it has them.
	 *
	 * @return array<string,mixed>
	 */
	private static function lang_arg(): array {
		$codes = array_column( self::languages(), 'code' );

		return array(
			'description' => __( 'Language of the shop texts (the theme\'s language code).', 'bs-store' ),
			'type'        => 'string',
			'default'     => '',
		) + ( array() === $codes ? array( 'pattern' => '^([a-z]{2,3})?$' ) : array( 'enum' => array_merge( array( '' ), $codes ) ) );
	}

	/**
	 * The theme's enabled languages, empty without the theme.
	 *
	 * @return array<int,array{code:string,name:string,default:bool}>
	 */
	private static function languages(): array {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return array();
		}
		$list = array();
		foreach ( bs_get_language_manager()->get_enabled() as $language ) {
			$list[] = array(
				'code'    => (string) ( $language['iso2'] ?? '' ),
				'name'    => (string) ( $language['native_name'] ?? '' ),
				'default' => ! empty( $language['is_default'] ),
			);
		}

		return $list;
	}

	/**
	 * Integer argument.
	 *
	 * @param string $description Description.
	 * @param int    $fallback    Default.
	 * @return array<string,mixed>
	 */
	private static function int_arg( string $description, int $fallback ): array {
		return array(
			'description' => $description,
			'type'        => 'integer',
			'default'     => $fallback,
			'minimum'     => 0,
			'maximum'     => 4294967295,
		);
	}

	/**
	 * Boolean argument (false by default).
	 *
	 * @param string $description Description.
	 * @return array<string,mixed>
	 */
	private static function bool_arg( string $description ): array {
		return array(
			'description' => $description,
			'type'        => 'boolean',
			'default'     => false,
		);
	}

	/**
	 * Optional amount argument.
	 *
	 * @param string $description Description.
	 * @return array<string,mixed>
	 */
	private static function price_arg( string $description ): array {
		return array(
			'description' => $description,
			'type'        => 'number',
			'minimum'     => 0,
		);
	}
}
