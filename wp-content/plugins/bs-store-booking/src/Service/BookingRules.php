<?php
/**
 * Small pure rules of bookings: statuses, price units, cancelling, start times.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Service;

use DateTimeImmutable;

/**
 * No database, no WordPress: every rule here is unit-tested.
 */
final class BookingRules {

	public const HELD      = 'held';
	public const CONFIRMED = 'confirmed';
	public const CANCELLED = 'cancelled';
	public const COMPLETED = 'completed';

	/** Price units: the product price is paid once per booking, per started hour or per time step. */
	public const PER_BOOKING = 'booking';
	public const PER_HOUR    = 'hour';
	public const PER_SLOT    = 'slot';

	/** Duration modes: one length, or a length the customer chooses between the shortest and the longest. */
	public const FIXED = 'fixed';
	public const RANGE = 'range';

	/**
	 * Units of a booking: the cart quantity of its line, so the store's own prices (taxes, groups, specific prices,
	 * quantity discounts, vouchers) apply to it.
	 *
	 * @param string $price_unit PER_*.
	 * @param int    $minutes    Length of the booking.
	 * @param int    $step       Time step in minutes.
	 */
	public static function units( string $price_unit, int $minutes, int $step ): int {
		return match ( $price_unit ) {
			self::PER_HOUR => max( 1, (int) ceil( $minutes / 60 ) ),
			self::PER_SLOT => $step > 0 ? max( 1, (int) ceil( $minutes / $step ) ) : 1,
			default        => 1,
		};
	}

	/**
	 * What an order status means for its bookings.
	 *
	 * @param int   $id_order_state New status.
	 * @param int[] $cancelling     Statuses that free the time: cancelled, refunded, payment error.
	 */
	public static function status_for_order_state( int $id_order_state, array $cancelling ): string {
		return in_array( $id_order_state, $cancelling, true ) ? self::CANCELLED : self::CONFIRMED;
	}

	/**
	 * Whether a customer may still cancel a booking.
	 *
	 * @param int $start Start (timestamp).
	 * @param int $now   Now (timestamp).
	 * @param int $hours Hours before the start until which customers may cancel; 0 = never.
	 */
	public static function customer_may_cancel( int $start, int $now, int $hours ): bool {
		return $hours > 0 && $now <= $start - $hours * 3600;
	}

	/**
	 * Timestamp of an ISO 8601 start with its offset ("2026-12-14T10:00:00+01:00" or "…Z"); null when not one.
	 * The offset is required: a local time alone is ambiguous on the day the clocks go back.
	 *
	 * @param string $value Value sent.
	 */
	public static function parse_start( string $value ): ?int {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $value, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		$date = DateTimeImmutable::createFromFormat( '' === $m[4] ? 'Y-m-d\TH:iP' : 'Y-m-d\TH:i:sP', $value );

		return false === $date ? null : $date->getTimestamp();
	}

	/**
	 * Whether a cart quantity of a bookable product is exactly what its held bookings cover. This replaces the stock
	 * check: a plain add-to-cart or a changed quantity has no booking behind it and is refused.
	 *
	 * @param int $wanted     Quantity the cart would hold.
	 * @param int $held_units Units of the cart's held bookings of the product.
	 */
	public static function quantity_matches( int $wanted, int $held_units ): bool {
		return $held_units > 0 && $wanted === $held_units;
	}

	/**
	 * Whether a customer may cancel an order with bookings from their account: every line of the order is a booking,
	 * every booking is theirs, confirmed, and starts at least $hours from now.
	 *
	 * @param array<int,array{id_customer:int,status:string,start:int}> $bookings      Bookings of the order.
	 * @param int                                                       $id_customer   Customer asking.
	 * @param bool                                                      $only_bookings Whether every order line is a bookable product.
	 * @param int                                                       $now           Now.
	 * @param int                                                       $hours         BS_BOOKING_CANCEL_HOURS.
	 */
	public static function order_cancellable( array $bookings, int $id_customer, bool $only_bookings, int $now, int $hours ): bool {
		if ( array() === $bookings || ! $only_bookings || $id_customer <= 0 ) {
			return false;
		}
		foreach ( $bookings as $booking ) {
			if ( $booking['id_customer'] !== $id_customer || self::CONFIRMED !== $booking['status'] || ! self::customer_may_cancel( $booking['start'], $now, $hours ) ) {
				return false;
			}
		}

		return true;
	}
}
