<?php
/**
 * Free start times of a bookable product.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Service;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure: everything it needs is passed in, so every rule is unit-tested.
 *
 * Rules:
 * - Opening hours come from the weekly rules, or from the date's exception when it has one (no ranges = closed).
 *   Touching or overlapping ranges are merged; a booking must fit inside one range.
 * - The booking itself must be inside the opening hours; its buffers may reach outside them (cleaning after the
 *   last booking of the day happens after closing).
 * - A booking S–E occupies S − buffer before … E + buffer after. That time is never sold: no other booking may
 *   overlap it. Buffers may overlap each other (the 15 minutes after one booking can be the 15 minutes before the
 *   next), so after 10:00–12:00 with 15 / 15 minutes the next booking may start at 12:15.
 * - With a capacity above 1, the busiest moment counts: at no moment may more bookings run than the capacity.
 * - An owner block takes every place, like a booking without buffers.
 * - Starts are steps from the start of each opening range, counted in real minutes (so the day the clocks change
 *   has one step more or fewer), not earlier than now + lead time, and on a date at most window_days ahead.
 */
final class SlotFinder {

	/** Most days one call works out. */
	public const MAX_DAYS = 62;

	/** Most starts in one day (one per minute). */
	private const MAX_STARTS = 1440;

	/**
	 * Constructor.
	 *
	 * @param DateTimeZone $tz Time zone of the opening hours (the site's).
	 */
	public function __construct( private readonly DateTimeZone $tz ) {}

	/**
	 * Free starts per date.
	 *
	 * @param array<string,mixed> $rules duration_min, duration_max, step, buffer_before, buffer_after (minutes), capacity,
	 *                                   lead (minutes), window_days (0 = no limit), weekly (ISO weekday => ranges),
	 *                                   exceptions (Y-m-d => ranges, [] = closed). A range is ["HH:MM", "HH:MM"].
	 * @param array<int,array>    $taken Bookings and holds (start, end: timestamps; before, after: their buffers in
	 *                                   minutes) and owner blocks (the same with block => true).
	 * @param int                 $now   Now (timestamp).
	 * @param string              $from  First date, Y-m-d.
	 * @param string              $to    Last date, Y-m-d.
	 * @return array<string,array<int,array{start:int,max:int}>> Date => starts with the longest free length (minutes).
	 */
	public function days( array $rules, array $taken, int $now, string $from, string $to ): array {
		$day      = new DateTimeImmutable( $from, $this->tz );
		$last     = new DateTimeImmutable( $to, $this->tz );
		$earliest = $now + max( 0, (int) $rules['lead'] ) * 60;
		$today    = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $this->tz );
		$latest   = (int) $rules['window_days'] > 0 ? $today->modify( '+' . (int) $rules['window_days'] . ' days' )->format( 'Y-m-d' ) : '9999-12-31';
		$out      = array();
		for ( $i = 0; $i < self::MAX_DAYS && $day <= $last; $i++ ) {
			$date         = $day->format( 'Y-m-d' );
			$out[ $date ] = $date > $latest ? array() : $this->day_starts( $rules, $taken, $date, $earliest );
			$day          = $day->modify( '+1 day' );
		}

		return $out;
	}

	/**
	 * Exception rows as one entry per date between $from and $to: [] for a closed date, else the special hours.
	 * A closed row wins over special hours on the same date; special hours of several rows add up.
	 *
	 * @param array<int,array<string,mixed>> $rows Rows: date_from, date_to (empty = one day), closed, hours.
	 * @param string                         $from First date.
	 * @param string                         $to   Last date.
	 * @return array<string,array<int,array{0:string,1:string}>>
	 */
	public static function exception_map( array $rows, string $from, string $to ): array {
		$map    = array();
		$closed = array();
		foreach ( $rows as $row ) {
			$start = (string) $row['date_from'];
			$end   = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $row['date_to'] ) && (string) $row['date_to'] > $start ? (string) $row['date_to'] : $start;
			$day   = new DateTimeImmutable( max( $start, $from ) );
			$count = min( self::MAX_DAYS, (int) $day->diff( new DateTimeImmutable( min( $end, $to ) ) )->format( '%r%a' ) + 1 );
			$hours = 1 === (int) $row['closed'] ? array() : ( Hours::parse( (string) $row['hours'] ) ?? array() );
			for ( $i = 0; $i < $count; $i++ ) {
				$date = $day->format( 'Y-m-d' );
				if ( array() === $hours ) {
					$closed[ $date ] = true;
				}
				$map[ $date ] = array_merge( $map[ $date ] ?? array(), $hours );
				$day          = $day->modify( '+1 day' );
			}
		}

		return array_merge( $map, array_map( static fn(): array => array(), $closed ) );
	}

	/**
	 * Free starts of one date.
	 *
	 * @param array<string,mixed> $rules    Rules.
	 * @param array<int,array>    $taken    Taken times.
	 * @param string              $date     Date.
	 * @param int                 $earliest Earliest start.
	 * @return array<int,array{start:int,max:int}>
	 */
	private function day_starts( array $rules, array $taken, string $date, int $earliest ): array {
		$weekday  = (int) ( new DateTimeImmutable( $date, $this->tz ) )->format( 'N' );
		$ranges   = $rules['exceptions'][ $date ] ?? $rules['weekly'][ $weekday ] ?? array();
		$step     = max( 1, (int) $rules['step'] ) * 60;
		$shortest = max( 1, (int) $rules['duration_min'] ) * 60;
		$starts   = array();
		foreach ( $this->merge( $this->stamps( $date, $ranges ) ) as $range ) {
			for ( $i = 0, $t = $range[0]; $i < self::MAX_STARTS && $t + $shortest <= $range[1]; $i++, $t += $step ) {
				$max = $t < $earliest ? 0 : $this->longest( $rules, $taken, $t, $range[1] );
				if ( $max > 0 ) {
					$starts[] = array(
						'start' => $t,
						'max'   => $max,
					);
				}
			}
		}

		return $starts;
	}

	/**
	 * Longest free length (minutes) of a booking starting at $start, 0 when even the shortest does not fit.
	 * Longer bookings only meet more, so the first length that does not fit ends the search.
	 *
	 * @param array<string,mixed> $rules Rules.
	 * @param array<int,array>    $taken Taken times.
	 * @param int                 $start Start.
	 * @param int                 $close End of the opening range.
	 */
	private function longest( array $rules, array $taken, int $start, int $close ): int {
		$shortest = max( 1, (int) $rules['duration_min'] );
		$longest  = max( $shortest, (int) $rules['duration_max'] );
		$step     = max( 1, (int) $rules['step'] );
		$best     = 0;
		for ( $minutes = $shortest; $minutes <= $longest; $minutes += $step ) {
			$end = $start + $minutes * 60;
			if ( $end > $close || ! self::fits( $rules, $taken, $start, $end ) ) {
				break;
			}
			$best = $minutes;
		}

		return $best;
	}

	/**
	 * Whether a booking from $start to $end fits next to what is taken.
	 * Taken item E and the new booking N conflict when N overlaps E's occupied time or E overlaps N's: together,
	 * when N overlaps E.start − max(E.before, N.after) … E.end + max(E.after, N.before).
	 *
	 * @param array<string,mixed> $rules Rules (capacity, buffer_before, buffer_after).
	 * @param array<int,array>    $taken Taken times.
	 * @param int                 $start Start.
	 * @param int                 $end   End.
	 */
	private static function fits( array $rules, array $taken, int $start, int $end ): bool {
		$capacity = max( 1, (int) $rules['capacity'] );
		$events   = array();
		foreach ( $taken as $item ) {
			$low  = (int) $item['start'] - max( (int) $item['before'], (int) $rules['buffer_after'] ) * 60;
			$high = (int) $item['end'] + max( (int) $item['after'], (int) $rules['buffer_before'] ) * 60;
			if ( $low < $end && $high > $start ) {
				$weight   = empty( $item['block'] ) ? 1 : $capacity;
				$events[] = array( max( $low, $start ), $weight );
				$events[] = array( min( $high, $end ), -$weight );
			}
		}
		// Ends before starts at the same moment: one booking ending at 12:00 and another starting then do not meet.
		usort( $events, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
		$running = 0;
		foreach ( $events as $event ) {
			$running += $event[1];
			if ( $running + 1 > $capacity ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Ranges of a date as timestamps.
	 *
	 * @param string                              $date   Date.
	 * @param array<int,array{0:string,1:string}> $ranges Ranges.
	 * @return array<int,array{0:int,1:int}>
	 */
	private function stamps( string $date, array $ranges ): array {
		$out = array();
		foreach ( $ranges as $range ) {
			$open  = ( new DateTimeImmutable( $date . ' ' . $range[0], $this->tz ) )->getTimestamp();
			$close = '24:00' === $range[1]
				? ( new DateTimeImmutable( $date, $this->tz ) )->modify( '+1 day' )->getTimestamp()
				: ( new DateTimeImmutable( $date . ' ' . $range[1], $this->tz ) )->getTimestamp();
			if ( $open < $close ) {
				$out[] = array( $open, $close );
			}
		}

		return $out;
	}

	/**
	 * Merges touching and overlapping ranges.
	 *
	 * @param array<int,array{0:int,1:int}> $ranges Ranges.
	 * @return array<int,array{0:int,1:int}>
	 */
	private function merge( array $ranges ): array {
		sort( $ranges );
		$merged = array();
		foreach ( $ranges as $range ) {
			$last = count( $merged ) - 1;
			if ( $last >= 0 && $range[0] <= $merged[ $last ][1] ) {
				$merged[ $last ][1] = max( $merged[ $last ][1], $range[1] );
				continue;
			}
			$merged[] = $range;
		}

		return $merged;
	}
}
