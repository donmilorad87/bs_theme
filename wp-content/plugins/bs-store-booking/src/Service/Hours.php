<?php
/**
 * Opening hours written as text: "09:00-12:00, 13:00-17:00".
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Service;

/**
 * The form the shop owner types hours in, and the ranges the slot finder reads. 24:00 may end a range.
 */
final class Hours {

	/** Most ranges in one text (a day split more often than this is a typing mistake). */
	private const MAX_RANGES = 12;

	/**
	 * Ranges of a text; [] for an empty text, null when it cannot be read.
	 *
	 * @param string $text Text such as "09:00-12:00, 13:00-17:00".
	 * @return array<int,array{0:string,1:string}>|null
	 */
	public static function parse( string $text ): ?array {
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}
		$parts = explode( ',', $text );
		if ( count( $parts ) > self::MAX_RANGES ) {
			return null;
		}
		$ranges = array();
		foreach ( $parts as $part ) {
			if ( 1 !== preg_match( '/^\s*(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})\s*$/', $part, $m ) ) {
				return null;
			}
			$from = self::time( (int) $m[1], (int) $m[2], false );
			$to   = self::time( (int) $m[3], (int) $m[4], true );
			if ( null === $from || null === $to || $from >= $to ) {
				return null;
			}
			$ranges[] = array( $from, $to );
		}

		return $ranges;
	}

	/**
	 * Text of ranges.
	 *
	 * @param array<int,array{0:string,1:string}>|null $ranges Ranges.
	 */
	public static function format( ?array $ranges ): string {
		return implode( ', ', array_map( static fn( array $r ): string => $r[0] . '-' . $r[1], $ranges ?? array() ) );
	}

	/**
	 * "HH:MM", or null when not a time of day (24:00 only as an end).
	 *
	 * @param int  $hour   Hour.
	 * @param int  $minute Minute.
	 * @param bool $is_end Whether the time ends a range.
	 */
	private static function time( int $hour, int $minute, bool $is_end ): ?string {
		$valid = $minute <= 59 && ( $hour <= 23 || ( $is_end && 24 === $hour && 0 === $minute ) );

		return $valid ? sprintf( '%02d:%02d', $hour, $minute ) : null;
	}
}
