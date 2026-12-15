<?php
/**
 * Dates of the admin calendar: which days a month, week or day view shows, and where previous / next lead.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Service;

use DateTimeImmutable;

/**
 * Pure date arithmetic on Y-m-d strings (no time zone: these are calendar days).
 */
final class CalendarGrid {

	public const VIEWS = array( 'month', 'week', 'day' );

	/**
	 * First and last day shown. A month shows whole weeks (Monday to Sunday) around it.
	 *
	 * @param string $view month | week | day.
	 * @param string $date Any day in the view.
	 * @return array{0:string,1:string}
	 */
	public static function range( string $view, string $date ): array {
		$day = new DateTimeImmutable( $date );
		if ( 'day' === $view ) {
			return array( $date, $date );
		}
		if ( 'week' === $view ) {
			$monday = $day->modify( '-' . ( (int) $day->format( 'N' ) - 1 ) . ' days' );

			return array( $monday->format( 'Y-m-d' ), $monday->modify( '+6 days' )->format( 'Y-m-d' ) );
		}
		$first = $day->modify( 'first day of this month' );
		$last  = $day->modify( 'last day of this month' );

		return array(
			$first->modify( '-' . ( (int) $first->format( 'N' ) - 1 ) . ' days' )->format( 'Y-m-d' ),
			$last->modify( '+' . ( 7 - (int) $last->format( 'N' ) ) . ' days' )->format( 'Y-m-d' ),
		);
	}

	/**
	 * Day the previous (-1) or next (+1) view starts from.
	 *
	 * @param string $view      month | week | day.
	 * @param string $date      Current day.
	 * @param int    $direction -1 or 1.
	 */
	public static function shift( string $view, string $date, int $direction ): string {
		$unit = array(
			'month' => 'month',
			'week'  => 'week',
			'day'   => 'day',
		)[ $view ] ?? 'month';
		$from = 'month' === $view ? ( new DateTimeImmutable( $date ) )->modify( 'first day of this month' ) : new DateTimeImmutable( $date );

		return $from->modify( ( $direction < 0 ? '-1 ' : '+1 ' ) . $unit )->format( 'Y-m-d' );
	}

	/**
	 * Every day from $from to $to.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 * @return string[]
	 */
	public static function days( string $from, string $to ): array {
		$days  = array();
		$day   = new DateTimeImmutable( $from );
		$count = min( 42, (int) $day->diff( new DateTimeImmutable( $to ) )->format( '%r%a' ) + 1 );
		for ( $i = 0; $i < $count; $i++ ) {
			$days[] = $day->format( 'Y-m-d' );
			$day    = $day->modify( '+1 day' );
		}

		return $days;
	}

	/**
	 * A valid view and day from the address, or the defaults (month, today).
	 *
	 * @param string $view  View asked for.
	 * @param string $date  Day asked for.
	 * @param string $today Today.
	 * @return array{0:string,1:string}
	 */
	public static function normalise( string $view, string $date, string $today ): array {
		$valid = 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100;

		return array( in_array( $view, self::VIEWS, true ) ? $view : 'month', $valid ? $date : $today );
	}
}
