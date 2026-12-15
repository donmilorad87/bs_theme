<?php
/**
 * Booking a product: free times, holding a time in a cart, following the order.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Service;

use BlazingSun\Store\Service\CustomizationService;
use BlazingSun\Store\Service\Transaction;
use BlazingSun\StoreBooking\Model\Booking;
use BlazingSun\StoreBooking\Model\BookingProduct;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Throwable;
use wpdb;

/**
 * No hooks, no superglobals: the controllers pass in the cart, the times and the order.
 */
final class BookingService {

	/**
	 * Constructor.
	 *
	 * @param wpdb              $db    WordPress database.
	 * @param DateTimeZone      $tz    Site time zone.
	 * @param BookingRepository $repo  Queries.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly DateTimeZone $tz,
		private readonly BookingRepository $repo
	) {}

	/**
	 * Service for the site.
	 *
	 * @param wpdb         $db WordPress database.
	 * @param DateTimeZone $tz Site time zone.
	 */
	public static function create( wpdb $db, DateTimeZone $tz ): self {
		return new self( $db, $tz, new BookingRepository( $db, $tz ) );
	}

	/**
	 * Queries.
	 */
	public function repository(): BookingRepository {
		return $this->repo;
	}

	/**
	 * Time zone.
	 */
	public function timezone(): DateTimeZone {
		return $this->tz;
	}

	/**
	 * Rules of a product as SlotFinder reads them, for the dates $from … $to.
	 *
	 * @param BookingProduct $settings Product settings.
	 * @param string         $from     First date.
	 * @param string         $to       Last date.
	 * @return array<string,mixed>
	 */
	public function rules( BookingProduct $settings, string $from, string $to ): array {
		$id    = (int) $settings->get( 'id_product' );
		$fixed = BookingRules::FIXED === $settings->get( 'duration_mode' );

		return array(
			'weekly'        => $this->repo->weekly( $id ),
			'exceptions'    => SlotFinder::exception_map( $this->repo->exceptions( $id, $from, $to ), $from, $to ),
			'duration_min'  => (int) $settings->get( 'duration_min' ),
			'duration_max'  => $fixed ? (int) $settings->get( 'duration_min' ) : (int) $settings->get( 'duration_max' ),
			'step'          => (int) $settings->get( 'slot_step_min' ),
			'buffer_before' => (int) $settings->get( 'buffer_before_min' ),
			'buffer_after'  => (int) $settings->get( 'buffer_after_min' ),
			'capacity'      => (int) $settings->get( 'capacity' ),
			'lead'          => (int) $settings->get( 'lead_time_min' ),
			'window_days'   => (int) $settings->get( 'window_days' ),
		);
	}

	/**
	 * Free starts of a bookable product per date. Tidies the holds first.
	 *
	 * @param BookingProduct $settings Product settings.
	 * @param string         $from     First date (Y-m-d).
	 * @param string         $to       Last date (Y-m-d), at most SlotFinder::MAX_DAYS after $from.
	 * @param int            $now      Now.
	 * @return array<string,array<int,array{start:int,max:int}>>
	 */
	public function availability( BookingProduct $settings, string $from, string $to, int $now ): array {
		$this->repo->tidy( $now );
		$rules = $this->rules( $settings, $from, $to );
		// A day before and after: buffers and blocks of the neighbouring days reach into the range.
		$start = ( new DateTimeImmutable( $from, $this->tz ) )->getTimestamp() - DAY_IN_SECONDS;
		$end   = ( new DateTimeImmutable( $to, $this->tz ) )->getTimestamp() + 2 * DAY_IN_SECONDS;
		$taken = $this->repo->taken( (int) $settings->get( 'id_product' ), $start, $end, $now );

		return ( new SlotFinder( $this->tz ) )->days( $rules, $taken, $now, $from, $to );
	}

	/**
	 * Holds a time for a cart: checks it is still free while the product is locked, then writes the cart line's
	 * personalisation (which shows the booking in the cart, the order and the shop's order page) and the booking.
	 * The caller then adds the units to the cart (CartService::add with the customization).
	 *
	 * @param int            $id_cart  Cart.
	 * @param BookingProduct $settings Product settings.
	 * @param int            $start    Start (timestamp).
	 * @param int            $minutes  Length.
	 * @param int            $now      Now.
	 * @return Booking The held booking.
	 * @throws DomainException With a message for the customer when the time cannot be held.
	 */
	public function hold( int $id_cart, BookingProduct $settings, int $start, int $minutes, int $now ): Booking {
		try {
			return Transaction::run( $this->db, fn(): Booking => $this->hold_locked( $id_cart, $settings, $start, $minutes, $now ) );
		} catch ( DomainException $e ) {
			throw $e;
		} catch ( Throwable $e ) {
			BookingRepository::log( 'Holding a time of product ' . (int) $settings->get( 'id_product' ) . ' for cart ' . $id_cart . ' failed: ' . $e->getMessage() );
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception kept for the log, not output.
			throw new DomainException( esc_html__( 'Your booking could not be saved. Please try again.', 'bs-store-booking' ), 0, $e );
		}
	}

	/**
	 * Inside the transaction: lock, check, write.
	 *
	 * @param int            $id_cart  Cart.
	 * @param BookingProduct $settings Product settings.
	 * @param int            $start    Start.
	 * @param int            $minutes  Length.
	 * @param int            $now      Now.
	 * @throws DomainException When the time is not free or the product cannot be booked.
	 */
	private function hold_locked( int $id_cart, BookingProduct $settings, int $start, int $minutes, int $now ): Booking {
		$id_product = (int) $settings->get( 'id_product' );
		if ( ! $this->repo->lock_product( $id_product ) ) {
			throw new DomainException( esc_html__( 'This product cannot be booked.', 'bs-store-booking' ) );
		}
		$date = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $this->tz )->format( 'Y-m-d' );
		if ( ! self::offered( $this->availability( $settings, $date, $date, $now )[ $date ] ?? array(), $start, $minutes, $this->rules( $settings, $date, $date ) ) ) {
			throw new DomainException( esc_html__( 'This time is no longer free. Please choose another one.', 'bs-store-booking' ) );
		}
		$end     = $start + $minutes * 60;
		$field   = $this->repo->customization_field();
		$custom  = 0 === $field ? 0 : ( new CustomizationService( $this->db ) )->save( $id_cart, $id_product, 0, array( $field => $this->label( $start, $end ) ), array() );
		$booking = new Booking(
			array(
				'id_product'       => $id_product,
				'id_cart'          => $id_cart,
				'id_customization' => $custom,
				'date_start'       => gmdate( 'Y-m-d H:i:s', $start ),
				'date_end'         => gmdate( 'Y-m-d H:i:s', $end ),
				'occupied_start'   => gmdate( 'Y-m-d H:i:s', $start - (int) $settings->get( 'buffer_before_min' ) * 60 ),
				'occupied_end'     => gmdate( 'Y-m-d H:i:s', $end + (int) $settings->get( 'buffer_after_min' ) * 60 ),
				'status'           => BookingRules::HELD,
				'hold_expires'     => gmdate( 'Y-m-d H:i:s', $now + (int) $settings->get( 'hold_minutes' ) * 60 ),
				'units'            => BookingRules::units( (string) $settings->get( 'price_unit' ), $minutes, (int) $settings->get( 'slot_step_min' ) ),
			)
		);
		if ( 0 === $custom || ! $booking->save() ) {
			throw new DomainException( esc_html__( 'Your booking could not be saved. Please try again.', 'bs-store-booking' ) );
		}

		return $booking;
	}

	/**
	 * Whether a start and length are among the free starts of a date.
	 *
	 * @param array<int,array{start:int,max:int}> $starts  Free starts.
	 * @param int                                 $start   Start.
	 * @param int                                 $minutes Length.
	 * @param array<string,mixed>                 $rules   Rules (duration_min, duration_max, step).
	 */
	public static function offered( array $starts, int $start, int $minutes, array $rules ): bool {
		$step = max( 1, (int) $rules['step'] );
		if ( $minutes < (int) $rules['duration_min'] || $minutes > (int) $rules['duration_max'] || 0 !== ( $minutes - (int) $rules['duration_min'] ) % $step ) {
			return false;
		}
		foreach ( $starts as $free ) {
			if ( $free['start'] === $start ) {
				return $minutes <= $free['max'];
			}
		}

		return false;
	}

	/**
	 * Undoes a hold whose cart line could not be added.
	 *
	 * @param Booking $booking Held booking.
	 */
	public function release( Booking $booking ): void {
		if ( ! $booking->delete() ) {
			BookingRepository::log( 'Releasing booking ' . $booking->id() . ' failed.' );
		}
	}

	/**
	 * A placed order confirms the bookings its cart held, takes over their prices and names them on the order lines
	 * (so the order emails, the invoice and the customer's account show the times). Safe to call twice.
	 *
	 * @param int $id_order    Order.
	 * @param int $id_cart     Its cart.
	 * @param int $id_customer Its customer.
	 * @param int $now         Now.
	 */
	public function confirm_order( int $id_order, int $id_cart, int $id_customer, int $now ): void {
		$details = $this->order_details( $id_order );
		foreach ( $this->repo->for_cart( $id_cart ) as $booking ) {
			if ( BookingRules::CANCELLED === $booking->get( 'status' ) || BookingRepository::utc( (string) $booking->get( 'hold_expires' ) ) <= $now ) {
				// Paid after the hold ran out (a slow payment page): the order stands, the shop owner checks the calendar.
				BookingRepository::log( 'Order ' . $id_order . ' confirmed booking ' . $booking->id() . ' after its hold ran out; check the calendar for an overlap.' );
			}
			$detail = $details[ (int) $booking->get( 'id_product' ) ] ?? null;
			$booking->set( 'id_order', $id_order );
			$booking->set( 'id_customer', $id_customer );
			$booking->set( 'status', BookingRules::CONFIRMED );
			$booking->set( 'total_tax_excl', null === $detail ? 0 : (float) $detail['unit_price_tax_excl'] * (int) $booking->get( 'units' ) );
			$booking->set( 'total_tax_incl', null === $detail ? 0 : (float) $detail['unit_price_tax_incl'] * (int) $booking->get( 'units' ) );
			if ( ! $booking->save() ) {
				BookingRepository::log( 'Confirming booking ' . $booking->id() . ' of order ' . $id_order . ' failed.' );
			}
		}
		$this->name_order_lines( $id_order, $details );
	}

	/**
	 * Sets the bookings of an order to the status its new order status means (cancelled, refunded, payment error:
	 * the time is free again). A cancelled booking is not brought back by a later status.
	 *
	 * @param int   $id_order       Order.
	 * @param int   $id_order_state New order status.
	 * @param int[] $cancelling     Order statuses that cancel bookings.
	 */
	public function follow_order_state( int $id_order, int $id_order_state, array $cancelling ): void {
		if ( BookingRules::CANCELLED !== BookingRules::status_for_order_state( $id_order_state, $cancelling ) ) {
			return;
		}
		foreach ( $this->repo->for_order( $id_order ) as $booking ) {
			if ( BookingRules::CANCELLED === $booking->get( 'status' ) ) {
				continue;
			}
			$booking->set( 'status', BookingRules::CANCELLED );
			if ( ! $booking->save() ) {
				BookingRepository::log( 'Cancelling booking ' . $booking->id() . ' of order ' . $id_order . ' failed.' );
			}
		}
	}

	/**
	 * "Mon 14 Dec 2026, 10:00–12:00" in the site's time zone and language.
	 *
	 * @param int $start Start.
	 * @param int $end   End.
	 */
	public function label( int $start, int $end ): string {
		$same_day = wp_date( 'Y-m-d', $start, $this->tz ) === wp_date( 'Y-m-d', $end, $this->tz );
		/* translators: 1: date, 2: start time, 3: end time (with its date when the booking ends on another day). */
		return sprintf( __( '%1$s, %2$s–%3$s', 'bs-store-booking' ), wp_date( 'D j M Y', $start, $this->tz ), wp_date( 'H:i', $start, $this->tz ), wp_date( $same_day ? 'H:i' : 'D j M Y H:i', $end, $this->tz ) );
	}

	/**
	 * Order lines of an order by product: id_order_detail, product_name and unit prices.
	 *
	 * @param int $id_order Order.
	 * @return array<int,array<string,string>>
	 */
	private function order_details( int $id_order ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_order_detail, product_id, product_name, unit_price_tax_excl, unit_price_tax_incl FROM %i WHERE id_order = %d', $this->db->prefix . 'bs_store_order_detail', $id_order ), ARRAY_A );

		return array_column( is_array( $rows ) ? $rows : array(), null, 'product_id' );
	}

	/**
	 * Adds the booked times to the names of the order lines: "Room — Mon 14 Dec 2026, 10:00–12:00".
	 *
	 * @param int                             $id_order Order.
	 * @param array<int,array<string,string>> $details  Order lines by product.
	 */
	private function name_order_lines( int $id_order, array $details ): void {
		$times = array();
		foreach ( $this->repo->for_order( $id_order ) as $booking ) {
			$times[ (int) $booking->get( 'id_product' ) ][] = $this->label( BookingRepository::utc( (string) $booking->get( 'date_start' ) ), BookingRepository::utc( (string) $booking->get( 'date_end' ) ) );
		}
		foreach ( $times as $id_product => $labels ) {
			$detail = $details[ $id_product ] ?? null;
			$text   = implode( '; ', $labels );
			if ( null === $detail || str_contains( (string) $detail['product_name'], $text ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = $this->db->update( $this->db->prefix . 'bs_store_order_detail', array( 'product_name' => mb_substr( $detail['product_name'] . ' — ' . $text, 0, 255 ) ), array( 'id_order_detail' => (int) $detail['id_order_detail'] ), array( '%s' ), array( '%d' ) );
			if ( false === $done ) {
				BookingRepository::log( 'Naming the booked times on order ' . $id_order . ' failed: ' . $this->db->last_error );
			}
		}
	}
}
