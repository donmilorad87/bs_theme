<?php
/**
 * Public booking routes of the store API (bs-store-front/v1): free times of a product, a time into the cart.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Controller;

use BlazingSun\Store\Controller\CartController;
use BlazingSun\Store\Model\Customization;
use BlazingSun\Store\Model\Product;
use BlazingSun\StoreBooking\Model\BookingProduct;
use BlazingSun\StoreBooking\Service\BookingRules;
use BlazingSun\StoreBooking\Service\BookingService;
use BlazingSun\StoreBooking\Service\SlotFinder;
use DateTimeImmutable;
use DomainException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Same permission rules as the store's cart routes: reading needs nothing (or a valid bearer token), a change needs
 * the REST nonce (or, with the headless API on, a token / X-BS-Cart). Both answers of a change are the whole cart.
 */
final class BookingApiController {

	/** Most days one availability request may cover. */
	public const MAX_DAYS = 42;

	/**
	 * Constructor.
	 *
	 * @param BookingService  $bookings Bookings.
	 * @param OrderController $orders   Stock rule (cart in this request).
	 * @param CartController  $cart_api The store's cart routes.
	 */
	public function __construct(
		private readonly BookingService $bookings,
		private readonly OrderController $orders,
		private readonly CartController $cart_api
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public function routes(): void {
		$date = array(
			'type'    => 'string',
			'pattern' => '^\d{4}-\d{2}-\d{2}$',
		);
		register_rest_route(
			CartController::API_NAMESPACE,
			'/booking/(?P<id_product>[1-9][0-9]{0,9})/availability',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'availability' ),
				'permission_callback' => array( $this->cart_api, 'can_read' ),
				'args'                => array(
					'from' => $date,
					'to'   => $date,
				),
			)
		);
		register_rest_route(
			CartController::API_NAMESPACE,
			'/booking/cart',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'add' ),
				'permission_callback' => array( $this->cart_api, 'can_change' ),
				'args'                => array(
					'id_product' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'start'      => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 32,
					),
					'duration'   => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
						'maximum'  => 10080,
					),
				),
			)
		);
	}

	/**
	 * GET /booking/<id_product>/availability?from=Y-m-d&to=Y-m-d (default: today and the next 13 days).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function availability( WP_REST_Request $request ) {
		$settings = $this->settings( absint( $request['id_product'] ) );
		if ( null === $settings ) {
			return new WP_Error( 'bs_store_booking_not_found', __( 'This product cannot be booked.', 'bs-store-booking' ), array( 'status' => 404 ) );
		}
		$range = self::range( (string) $request['from'], (string) $request['to'], $this->bookings->timezone() );
		if ( null === $range ) {
			/* translators: %d: largest number of days. */
			return new WP_Error( 'bs_store_booking_range', sprintf( __( 'Choose dates in order, at most %d days apart.', 'bs-store-booking' ), self::MAX_DAYS ), array( 'status' => 400 ) );
		}
		$days = $this->bookings->availability( $settings, $range[0], $range[1], time() );
		$out  = array();
		foreach ( $days as $date => $starts ) {
			$out[] = array(
				'date'   => $date,
				'starts' => array_map(
					fn( array $s ): array => array(
						'start' => wp_date( 'c', $s['start'], $this->bookings->timezone() ),
						'time'  => wp_date( 'H:i', $s['start'], $this->bookings->timezone() ),
						'max'   => $s['max'],
					),
					$starts
				),
			);
		}
		$response = new WP_REST_Response( $this->describe( $settings ) + array( 'days' => $out ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * POST /booking/cart {id_product, start (ISO 8601 with offset), duration (minutes)}: holds the time and adds it to
	 * the cart as its own personalised line units. Answers with the whole cart, like the store's cart routes.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function add( WP_REST_Request $request ): WP_REST_Response {
		$carts    = $this->cart_api->service();
		$settings = $this->settings( absint( $request['id_product'] ) );
		$start    = BookingRules::parse_start( (string) $request['start'] );
		if ( null === $settings || null === $start ) {
			return $this->cart_api->respond( $carts, array( __( 'Please choose a date and a time.', 'bs-store-booking' ) ), false );
		}
		$cart = $carts->current( true );
		if ( null === $cart ) {
			return $this->cart_api->respond( $carts, array( __( 'Your cart could not be saved. Please try again.', 'bs-store-booking' ) ), false );
		}
		try {
			$booking = $this->bookings->hold( $cart->id(), $settings, $start, absint( $request['duration'] ), time() );
		} catch ( DomainException $e ) {
			return $this->cart_api->respond( $carts, array( $e->getMessage() ), true );
		}
		$id_product = (int) $settings->get( 'id_product' );
		$custom     = (int) $booking->get( 'id_customization' );
		$errors     = $this->orders->with_cart( $cart->id(), static fn(): array => $carts->add( $id_product, 0, (int) $booking->get( 'units' ), $custom ) );
		if ( array() !== $errors ) {
			$this->bookings->release( $booking );
			Customization::discard( $custom );
		}

		return $this->cart_api->respond( $carts, $errors, true );
	}

	/**
	 * Settings of a product customers can book now (bookable, enabled, orderable), or null.
	 *
	 * @param int $id_product Product.
	 */
	private function settings( int $id_product ): ?BookingProduct {
		$product  = Product::find( $id_product );
		$settings = null === $product || 1 !== (int) $product->get( 'active' ) || 1 !== (int) $product->get( 'available_for_order' ) ? null : BookingProduct::for_product( $id_product );

		return null !== $settings && 1 === (int) $settings->get( 'is_bookable' ) ? $settings : null;
	}

	/**
	 * What the booking form needs besides the free times.
	 *
	 * @param BookingProduct $settings Product settings.
	 * @return array<string,mixed>
	 */
	private function describe( BookingProduct $settings ): array {
		$fixed = BookingRules::FIXED === $settings->get( 'duration_mode' );

		return array(
			'id_product' => (int) $settings->get( 'id_product' ),
			'timezone'   => $this->bookings->timezone()->getName(),
			'duration'   => array(
				'mode' => $fixed ? BookingRules::FIXED : BookingRules::RANGE,
				'min'  => (int) $settings->get( 'duration_min' ),
				'max'  => $fixed ? (int) $settings->get( 'duration_min' ) : (int) $settings->get( 'duration_max' ),
				'step' => (int) $settings->get( 'slot_step_min' ),
			),
			'price_unit' => (string) $settings->get( 'price_unit' ),
		);
	}

	/**
	 * Dates asked for, checked: [from, to], or null when not in order or too far apart.
	 *
	 * @param string             $from First date ('' = today).
	 * @param string             $to   Last date ('' = 13 days after the first).
	 * @param \DateTimeZone      $tz   Site time zone.
	 * @return array{0:string,1:string}|null
	 */
	public static function range( string $from, string $to, \DateTimeZone $tz ): ?array {
		$valid = static fn( string $d ): bool => 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		$from  = $valid( $from ) ? $from : ( new DateTimeImmutable( 'now', $tz ) )->format( 'Y-m-d' );
		$to    = $valid( $to ) ? $to : ( new DateTimeImmutable( $from, $tz ) )->modify( '+13 days' )->format( 'Y-m-d' );
		$days  = (int) ( new DateTimeImmutable( $from, $tz ) )->diff( new DateTimeImmutable( $to, $tz ) )->format( '%r%a' );

		return $days < 0 || $days >= min( self::MAX_DAYS, SlotFinder::MAX_DAYS ) ? null : array( $from, $to );
	}
}
