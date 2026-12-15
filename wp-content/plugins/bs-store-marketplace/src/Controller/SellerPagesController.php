<?php
/**
 * Public side: the seller dashboard under /<store>/seller/… (apply, dashboard, products, orders, exchanges, payouts, profile),
 * every shop's own page /<store>/seller/<address>/, and "My shop" in the My account menu.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Controller;

use BlazingSun\Store\Controller\StorefrontController;
use BlazingSun\Store\Service\ProductPresenter;
use BlazingSun\Store\Service\StorefrontPages;
use BlazingSun\Store\Service\StoreSchema;
use BlazingSun\StoreMarketplace\Exchange\ExchangeController;
use BlazingSun\StoreMarketplace\Exchange\Exchanges;
use BlazingSun\StoreMarketplace\Marketplace;
use BlazingSun\StoreMarketplace\Model\Seller;
use BlazingSun\StoreMarketplace\Model\SellerOrder;
use BlazingSun\StoreMarketplace\Model\SellerProduct;
use BlazingSun\StoreMarketplace\Service\SellerAccess;
use BlazingSun\StoreMarketplace\Service\SellerCatalog;
use BlazingSun\StoreMarketplace\Service\SellerRules;

/**
 * Store hooks used: bs_store_pages, bs_store_page_view, bs_store_account_menu. Dashboard pages are never cached
 * (bs_store_pages pages are kept out of the static cache) and are noindex.
 */
final class SellerPagesController {

	/** Dashboard path below the store base => section. */
	public const SECTIONS = array(
		'seller'                   => 'dashboard',
		'seller/apply'             => 'apply',
		'seller/products'          => 'products',
		'seller/product'           => 'product',
		'seller/orders'            => 'orders',
		'seller/order'             => 'order',
		'seller/payouts'           => 'payouts',
		'seller/profile'           => 'profile',
		'seller/exchanges'         => 'exchanges',
		'seller/exchange'          => 'exchange',
		'seller/exchanges/new'     => 'exchange-offer',
		'seller/exchange/checkout' => 'exchange-checkout',
	);

	/** Route prefix of the dashboard sections and route of a shop page. */
	private const ROUTE = 'mp_';
	private const SHOP  = 'mp_shop';

	/**
	 * Seller whose shop page the current request asks for.
	 *
	 * @var Seller|null
	 */
	private ?Seller $shop = null;

	/**
	 * Constructor.
	 *
	 * @param Marketplace      $market    Marketplace services.
	 * @param ProductPresenter $presenter The store's product cards.
	 * @param string           $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly Marketplace $market,
		private readonly ProductPresenter $presenter,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into BS Store.
	 */
	public function register(): void {
		add_filter( 'bs_store_pages', array( $this, 'pages' ) );
		add_filter( 'bs_store_page_view', array( $this, 'view' ), 10, 2 );
		add_filter( 'bs_store_account_menu', array( $this, 'account_menu' ) );
	}

	/**
	 * Filter bs_store_pages: the dashboard pages, and the shop page asked for when that shop is open.
	 *
	 * @param mixed $pages Pages.
	 * @return array<string,string>
	 */
	public function pages( $pages ): array {
		$pages = is_array( $pages ) ? $pages : array();
		foreach ( self::SECTIONS as $path => $section ) {
			$pages[ $path ] = self::ROUTE . $section;
		}
		$path = trim( rawurldecode( (string) get_query_var( StorefrontController::QUERY_VAR ) ), '/' );
		if ( 1 === preg_match( '#^seller/([a-z0-9-]{3,64})$#', $path, $m ) && ! isset( self::SECTIONS[ $path ] ) ) {
			$seller = Seller::by_slug( $m[1] );
			if ( null !== $seller && $seller->is_active() ) {
				$this->shop     = $seller;
				$pages[ $path ] = self::SHOP;
			}
		}

		return $pages;
	}

	/**
	 * Filter bs_store_account_menu: "My shop".
	 *
	 * @param mixed $menu Menu entries.
	 * @return array<int,array<string,mixed>>
	 */
	public function account_menu( $menu ): array {
		$menu   = is_array( $menu ) ? $menu : array();
		$menu[] = array(
			'label'   => __( 'My shop', 'bs-store-marketplace' ),
			'url'     => bs_store_links()->page( 'seller' ),
			'current' => false,
		);

		return $menu;
	}

	/**
	 * Filter bs_store_page_view: views of the marketplace pages.
	 *
	 * @param mixed $view  View so far.
	 * @param mixed $route Route.
	 * @return mixed
	 */
	public function view( $view, $route ) {
		if ( self::SHOP === $route && null !== $this->shop ) {
			return $this->shop_view( $this->shop );
		}
		$section = is_string( $route ) && str_starts_with( $route, self::ROUTE ) ? substr( $route, strlen( self::ROUTE ) ) : '';
		if ( ! in_array( $section, self::SECTIONS, true ) ) {
			return $view;
		}
		$this->enqueue();

		return $this->dashboard_view( $section );
	}

	/**
	 * The public page of a shop: logo, banner, description and its products (the store's product list).
	 *
	 * @param Seller $seller Open shop.
	 * @return array<string,mixed>
	 */
	private function shop_view( Seller $seller ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- page number and sort order only choose what is shown.
		$page  = isset( $_GET['pg'] ) ? max( 1, absint( wp_unslash( $_GET['pg'] ) ) ) : 1;
		$order = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
		// phpcs:enable
		$order    = in_array( $order, StorefrontPages::SORTS, true ) ? $order : 'position';
		$per_page = max( 1, min( 100, (int) $this->market->config->get( 'BS_PRODUCTS_PER_PAGE', '12' ) ) );
		$found    = $this->market->catalog->products( $seller->id(), $this->market->catalog->visitor_groups(), $page, $per_page, $order );
		$cards    = $this->presenter->cards( $found['rows'] );
		$pages    = (int) ceil( $found['total'] / $per_page );
		$url      = SellerCatalog::url( $seller );
		$name     = (string) $seller->get( 'shop_name' );
		$this->enqueue();

		return array(
			'template'         => 'marketplace-shop',
			'title'            => $name,
			'description'      => (string) $seller->get( 'description' ),
			'logo'             => (int) $seller->get( 'id_logo' ),
			'banner'           => (int) $seller->get( 'id_banner' ),
			'canonical'        => $url,
			'breadcrumb'       => $this->crumbs( $name, $url ),
			'products'         => $cards,
			'total'            => $found['total'],
			'page'             => max( 1, min( $page, max( 1, $pages ) ) ),
			'pages'            => $pages,
			'order'            => $order,
			'order_default'    => 'position',
			'sorts'            => StorefrontPages::SORTS,
			'schema'           => array() === $cards ? array() : array( StoreSchema::item_list( $cards ) ),
			'meta_title'       => $name,
			'meta_description' => mb_substr( wp_strip_all_tags( (string) $seller->get( 'description' ) ), 0, 160 ),
			'image'            => (int) ( $seller->get( 'id_banner' ) ? $seller->get( 'id_banner' ) : $seller->get( 'id_logo' ) ),
			'og_type'          => 'website',
		);
	}

	/**
	 * View of one dashboard section; what a visitor may see depends on who they are.
	 *
	 * @param string $section Section.
	 * @return array<string,mixed>
	 */
	private function dashboard_view( string $section ): array {
		$user   = get_current_user_id();
		$seller = Seller::for_user( $user );
		if ( null === $seller && 'dashboard' === $section ) {
			$section = 'apply';
		}
		$title = self::titles()[ $section ];
		$view  = array(
			'template'         => 'marketplace-seller',
			'section'          => $section,
			'title'            => $title,
			'canonical'        => bs_store_links()->page( array_search( $section, self::SECTIONS, true ) ),
			'noindex'          => true,
			'breadcrumb'       => $this->crumbs( $title, bs_store_links()->page( 'seller' ) ),
			'schema'           => array(),
			'meta_title'       => '',
			'meta_description' => '',
			'image'            => 0,
			'og_type'          => 'website',
			'signed_in'        => $user > 0,
			'login_url'        => bs_store_links()->my_account(),
			'seller'           => $seller,
			'statuses'         => self::seller_statuses(),
			'menu'             => $this->menu( $section, $seller ),
			'form'             => SellerFormsController::take_form( $user ),
			'notice'           => SellerFormsController::notice(),
			'shop_url'         => null === $seller ? '' : SellerCatalog::url( $seller ),
			'money'            => array( $this->market->sellers, 'money' ),
		);
		if ( $user <= 0 || ( null === $seller && 'apply' !== $section ) ) {
			return $view;
		}

		return $view + $this->section_data( $section, $seller );
	}

	/**
	 * Data of a section for a signed-in user. Every object is looked up through SellerAccess (own ones only).
	 *
	 * @param string      $section Section.
	 * @param Seller|null $seller  The user's seller (null only on apply).
	 * @return array<string,mixed>
	 */
	private function section_data( string $section, ?Seller $seller ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an id to show; ownership is checked below.
		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		if ( null === $seller ) {
			return array( 'countries' => $this->market->sellers->countries() );
		}

		return match ( $section ) {
			'dashboard' => $this->dashboard_data( $seller ),
			'products'  => array( 'rows' => $this->product_rows( $seller ) ),
			'product'   => $this->product_data( $seller, $id ),
			'orders'    => array( 'rows' => $this->order_rows( $seller, 200 ) ),
			'order'     => $this->order_data( $seller, $id ),
			'payouts'   => array(
				'balance' => $this->market->sellers->balance( $seller ),
				'payouts' => $this->market->sellers->payouts( $seller ),
			),
			'profile', 'apply' => array( 'countries' => $this->market->sellers->countries() ),
			'exchanges', 'exchange', 'exchange-offer', 'exchange-checkout' => ( new ExchangeController( Exchanges::get(), $this->market->config ) )->page( $section, $seller, $id ),
			default     => array(),
		};
	}

	/**
	 * Dashboard: balance, number of products, orders to ship.
	 *
	 * @param Seller $seller Seller.
	 * @return array<string,mixed>
	 */
	private function dashboard_data( Seller $seller ): array {
		$orders = $this->order_rows( $seller, 200 );

		return array(
			'balance'  => $this->market->sellers->balance( $seller ),
			'products' => $this->market->products->count( $seller ),
			'to_ship'  => array_values( array_filter( $orders, static fn( array $o ): bool => SellerOrder::NEW === $o['status'] ) ),
			'sales'    => count( array_filter( $orders, static fn( array $o ): bool => SellerOrder::CANCELLED !== $o['status'] ) ),
		);
	}

	/**
	 * The seller's products for the list.
	 *
	 * @param Seller $seller Seller.
	 * @return array<int,array<string,mixed>>
	 */
	private function product_rows( Seller $seller ): array {
		$rows = array();
		foreach ( SellerProduct::paginate(
			array(
				'where'    => array( 'id_seller' => $seller->id() ),
				'orderby'  => 'date_add',
				'order'    => 'DESC',
				'per_page' => 1000,
			)
		)['rows'] as $owned ) {
			$view = $this->market->products->view( $owned );
			if ( null !== $view ) {
				$rows[] = $view;
			}
		}

		return $rows;
	}

	/**
	 * The product form: a new product, or one of the seller's own (another seller's id shows "not found").
	 *
	 * @param Seller $seller Seller.
	 * @param int    $id     Product id, 0 for a new one.
	 * @return array<string,mixed>
	 */
	private function product_data( Seller $seller, int $id ): array {
		$owned = $id > 0 ? SellerAccess::product( $seller, $id ) : null;

		return array(
			'product'   => null === $owned ? null : $this->market->products->view( $owned ),
			'not_found' => $id > 0 && null === $owned,
			'context'   => $this->market->products->context(),
			'may_sell'  => SellerAccess::may_sell( $seller ),
		);
	}

	/**
	 * The seller's order parts, newest first.
	 *
	 * @param Seller $seller Seller.
	 * @param int    $limit  Most rows.
	 * @return array<int,array<string,mixed>>
	 */
	private function order_rows( Seller $seller, int $limit ): array {
		return array_map(
			fn( SellerOrder $part ): array => $this->market->orders->view( $part ),
			SellerOrder::paginate(
				array(
					'where'    => array( 'id_seller' => $seller->id() ),
					'orderby'  => 'id_mp_order',
					'order'    => 'DESC',
					'per_page' => $limit,
				)
			)['rows']
		);
	}

	/**
	 * One of the seller's orders (only their lines), or "not found".
	 *
	 * @param Seller $seller   Seller.
	 * @param int    $id_order Store order id.
	 * @return array<string,mixed>
	 */
	private function order_data( Seller $seller, int $id_order ): array {
		$part = SellerAccess::order( $seller, $id_order );

		return array(
			'order'     => null === $part ? null : $this->market->orders->view( $part ),
			'not_found' => null === $part,
			'may_sell'  => SellerAccess::may_sell( $seller ),
		);
	}

	/**
	 * Dashboard menu.
	 *
	 * @param string      $current Current section.
	 * @param Seller|null $seller  Seller.
	 * @return array<int,array{label:string,url:string,current:bool}>
	 */
	private function menu( string $current, ?Seller $seller ): array {
		$sections = null === $seller ? array( 'apply' ) : array( 'dashboard', 'products', 'orders', 'exchanges', 'payouts', 'profile' );
		$menu     = array();
		foreach ( $sections as $section ) {
			$menu[] = array(
				'label'   => self::titles()[ $section ],
				'url'     => bs_store_links()->page( (string) array_search( $section, self::SECTIONS, true ) ),
				'current' => $section === $current || ( 'product' === $current && 'products' === $section ) || ( 'order' === $current && 'orders' === $section ) || ( 'exchanges' === $section && str_starts_with( $current, 'exchange' ) ),
			);
		}
		$menu[] = array(
			'label'   => __( 'Back to my account', 'bs-store-marketplace' ),
			'url'     => bs_store_links()->my_account(),
			'current' => false,
		);

		return $menu;
	}

	/**
	 * Titles of the sections.
	 *
	 * @return array<string,string>
	 */
	private static function titles(): array {
		return array(
			'dashboard'         => __( 'My shop', 'bs-store-marketplace' ),
			'apply'             => __( 'Open your shop', 'bs-store-marketplace' ),
			'products'          => __( 'My products', 'bs-store-marketplace' ),
			'product'           => __( 'Product', 'bs-store-marketplace' ),
			'orders'            => __( 'Orders of my shop', 'bs-store-marketplace' ),
			'order'             => __( 'Order', 'bs-store-marketplace' ),
			'payouts'           => __( 'Earnings and payouts', 'bs-store-marketplace' ),
			'profile'           => __( 'Shop profile', 'bs-store-marketplace' ),
			'exchanges'         => __( 'Exchanges', 'bs-store-marketplace' ),
			'exchange'          => __( 'Exchange', 'bs-store-marketplace' ),
			'exchange-offer'    => __( 'Offer an exchange', 'bs-store-marketplace' ),
			'exchange-checkout' => __( 'Exchange checkout', 'bs-store-marketplace' ),
		);
	}

	/**
	 * Labels of the seller statuses as the seller reads them.
	 *
	 * @return array<string,string>
	 */
	private static function seller_statuses(): array {
		return array(
			SellerRules::PENDING   => __( 'We are checking your application. You can prepare your profile meanwhile.', 'bs-store-marketplace' ),
			SellerRules::ACTIVE    => __( 'Your shop is open.', 'bs-store-marketplace' ),
			SellerRules::SUSPENDED => __( 'Your shop is suspended: your products are hidden. Please contact us.', 'bs-store-marketplace' ),
			SellerRules::REJECTED  => __( 'Your application was not accepted. You can change your details and apply again.', 'bs-store-marketplace' ),
		);
	}

	/**
	 * Breadcrumb: home, shop, this page.
	 *
	 * @param string $label Page label.
	 * @param string $url   Page address.
	 * @return array<int,array{label:string,url:string}>
	 */
	private function crumbs( string $label, string $url ): array {
		return array(
			array(
				'label' => __( 'Home', 'bs-store-marketplace' ),
				'url'   => home_url( '/' ),
			),
			array(
				'label' => __( 'Shop', 'bs-store-marketplace' ),
				'url'   => bs_store_links()->home(),
			),
			array(
				'label' => $label,
				'url'   => $url,
			),
		);
	}

	/**
	 * Style of the marketplace pages.
	 */
	private function enqueue(): void {
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_style( 'bs-store-marketplace-public', plugins_url( 'assets/css/marketplace-public.css', $this->plugin_file ), array( 'bs-store-public' ), $version );
	}
}
