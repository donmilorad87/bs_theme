<?php
/**
 * Public side: the booking form on a bookable product's page and the "My bookings" page of the store.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Controller;

use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Model\Order;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\StoreText;
use BlazingSun\StoreBooking\Model\BookingProduct;
use BlazingSun\StoreBooking\Service\BookingRepository;
use BlazingSun\StoreBooking\Service\BookingService;

/**
 * Store hooks used: bs_store_product_replaces_cart_form, bs_store_product_buy, bs_store_pages, bs_store_page_view.
 */
final class StorefrontBookingController {

	/** Path of "My bookings" below the store base. */
	public const PAGE_PATH = 'my-bookings';

	/** Route of "My bookings". */
	public const ROUTE = 'booking_account';

	/**
	 * Constructor.
	 *
	 * @param BookingService  $bookings    Bookings.
	 * @param OrderController $orders      Order rules (who may cancel).
	 * @param string          $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly BookingService $bookings,
		private readonly OrderController $orders,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into BS Store.
	 */
	public function register(): void {
		add_filter( 'bs_store_product_replaces_cart_form', array( $this, 'replaces_form' ), 10, 2 );
		add_action( 'bs_store_product_buy', array( $this, 'form' ) );
		add_filter( 'bs_store_pages', array( $this, 'pages' ) );
		add_filter( 'bs_store_page_view', array( $this, 'view' ), 10, 2 );
		add_filter( 'bs_store_account_menu', array( $this, 'account_menu' ) );
	}

	/**
	 * Adds "My bookings" to the My account menu.
	 *
	 * @param mixed $menu Menu entries.
	 * @return array<int,array<string,mixed>>
	 */
	public function account_menu( $menu ): array {
		$menu   = is_array( $menu ) ? $menu : array();
		$menu[] = array(
			'label'   => __( 'My bookings', 'bs-store-booking' ),
			'url'     => self::page_url(),
			'current' => false,
		);

		return $menu;
	}

	/**
	 * Address of "My bookings".
	 */
	public static function page_url(): string {
		return bs_store_links()->page( self::PAGE_PATH );
	}

	/**
	 * Filter bs_store_product_replaces_cart_form: a bookable product has the booking form instead.
	 *
	 * @param mixed $replaces Decision so far.
	 * @param mixed $args     Product view.
	 */
	public function replaces_form( $replaces, $args ): bool {
		return (bool) $replaces || ( is_array( $args ) && BookingProduct::bookable( (int) ( $args['id'] ?? 0 ) ) );
	}

	/**
	 * Action bs_store_product_buy: the booking form (date, start, length) of a bookable product. The page is the same
	 * for every visitor (it may be served from the static cache); the free times come from the API in the browser.
	 *
	 * @param mixed $args Product view.
	 */
	public function form( $args ): void {
		$id = is_array( $args ) ? (int) ( $args['id'] ?? 0 ) : 0;
		if ( ! BookingProduct::bookable( $id ) ) {
			return;
		}
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_style( 'bs-store-booking-public', plugins_url( 'assets/css/booking-public.css', $this->plugin_file ), array(), $version );
		$classes = plugins_url( 'assets/js/public/classes/BookingForm.js', $this->plugin_file );
		wp_register_script_module( $classes, $classes, array(), $version );
		wp_enqueue_script_module(
			'bs-store-booking-public',
			plugins_url( 'assets/js/public/bootstrap.js', $this->plugin_file ),
			array(
				array(
					'id'     => $classes,
					'import' => 'dynamic',
				),
			),
			$version
		);
		bs_store_template_part(
			'booking-form',
			array(
				'id'         => $id,
				'show_price' => ! empty( $args['show_price'] ),
				'can_buy'    => ! empty( $args['can_buy'] ) || ! empty( $args['show_price'] ),
			)
		);
	}

	/**
	 * Filter bs_store_pages: "My bookings".
	 *
	 * @param mixed $pages Pages.
	 * @return array<string,string>
	 */
	public function pages( $pages ): array {
		return ( is_array( $pages ) ? $pages : array() ) + array( self::PAGE_PATH => self::ROUTE );
	}

	/**
	 * Filter bs_store_page_view: the view of "My bookings".
	 *
	 * @param mixed $view  View so far.
	 * @param mixed $route Route.
	 * @return mixed
	 */
	public function view( $view, $route ) {
		if ( self::ROUTE !== $route ) {
			return $view;
		}
		$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
		wp_enqueue_style( 'bs-store-booking-public', plugins_url( 'assets/css/booking-public.css', $this->plugin_file ), array(), $version );
		$title    = __( 'My bookings', 'bs-store-booking' );
		$customer = is_user_logged_in() ? Customer::find_by_user( get_current_user_id() ) : null;

		return array(
			'template'         => 'booking-account',
			'title'            => $title,
			'canonical'        => self::page_url(),
			'noindex'          => true,
			'breadcrumb'       => array(
				array(
					'label' => __( 'Shop', 'bs-store-booking' ),
					'url'   => bs_store_links()->home(),
				),
				array(
					'label' => $title,
					'url'   => self::page_url(),
				),
			),
			'schema'           => array(),
			'meta_title'       => '',
			'meta_description' => '',
			'image'            => 0,
			'og_type'          => 'website',
			'signed_in'        => null !== $customer,
			'login_url'        => bs_store_links()->my_account(),
			'account_url'      => bs_store_links()->my_account(),
			'groups'           => null === $customer ? array() : $this->groups( $customer->id() ),
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of three fixed messages.
			'notice'           => isset( $_GET['bs_booking_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_booking_notice'] ) ) : '',
		);
	}

	/**
	 * The customer's bookings, upcoming first then past, each with its order and whether it can be cancelled.
	 *
	 * @param int $id_customer Customer.
	 * @return array{upcoming:array<int,array<string,mixed>>,past:array<int,array<string,mixed>>}
	 */
	private function groups( int $id_customer ): array {
		$groups = array(
			'upcoming' => array(),
			'past'     => array(),
		);
		$now    = time();
		foreach ( $this->bookings->repository()->for_customer( $id_customer ) as $booking ) {
			$start            = BookingRepository::utc( (string) $booking->get( 'date_start' ) );
			$end              = BookingRepository::utc( (string) $booking->get( 'date_end' ) );
			$order            = Order::find( (int) $booking->get( 'id_order' ) );
			$key              = $end > $now ? 'upcoming' : 'past';
			$row              = array(
				'id_order'   => (int) $booking->get( 'id_order' ),
				'reference'  => null === $order ? '' : (string) $order->get( 'reference' ),
				'product'    => $this->product_name( (int) $booking->get( 'id_product' ) ),
				'when'       => $this->bookings->label( $start, $end ),
				'status'     => (string) $booking->get( 'status' ),
				'order_url'  => bs_store_links()->my_account( 'order', array( 'id_order' => (int) $booking->get( 'id_order' ) ) ),
				'cancelable' => null !== $order && $this->orders->cancellable( $order, $id_customer ),
			);
			$groups[ $key ][] = $row;
		}
		$groups['upcoming'] = array_reverse( $groups['upcoming'] );

		return $groups;
	}

	/**
	 * Name of a product, in the current language.
	 *
	 * @param int $id_product Product.
	 */
	private function product_name( int $id_product ): string {
		$product = Product::find( $id_product );

		return null === $product ? '' : wp_strip_all_tags( StoreText::get( (string) $product->get( 'name' ) ) );
	}
}
