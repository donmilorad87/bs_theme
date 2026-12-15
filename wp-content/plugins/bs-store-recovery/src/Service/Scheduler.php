<?php
/**
 * Which reminder of the sequence is due for an abandoned cart, through which channel kinds, or until when to wait.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure (no database, no WordPress): delays count from the cart's last activity; quiet hours (shop's time zone) keep
 * SMS and push out of the night, a step left with no kind waits for the morning; one reminder per contact within the
 * frequency cap, whatever the cart.
 */
final class Scheduler {

	/** Kinds a step may name. */
	public const KINDS = array( 'push', 'sms', 'email' );

	/** Kinds that never go out during quiet hours. */
	private const LOUD = array( 'push', 'sms' );

	/**
	 * Constructor.
	 *
	 * @param DateTimeZone $tz          Shop's time zone.
	 * @param int          $quiet_start Hour (0–23) the quiet hours start.
	 * @param int          $quiet_end   Hour (0–23) they end; equal to the start = no quiet hours.
	 * @param int          $cap_hours   At most one reminder per contact in this many hours (0 = no cap).
	 */
	public function __construct(
		private readonly DateTimeZone $tz,
		private readonly int $quiet_start,
		private readonly int $quiet_end,
		private readonly int $cap_hours
	) {}

	/**
	 * Decision for one cart.
	 *
	 * @param array{date_activity:int,reminders:int}                                           $row          Row (date_activity Unix time; reminders = position of the last step done).
	 * @param array<int,array{position:int,active:int,delay_minutes:int,channels:string}> $steps        Steps of the cart's kind.
	 * @param int                                                                              $now          Unix time.
	 * @param int|null                                                                         $last_contact When this contact last got a reminder (any cart), null for never.
	 * @return array{action:string,until?:int,step?:array<string,mixed>,kinds?:string[]} send, wait or done.
	 */
	public function decide( array $row, array $steps, int $now, ?int $last_contact ): array {
		$step = self::next_step( $steps, (int) $row['reminders'] );
		if ( null === $step ) {
			return array( 'action' => 'done' );
		}
		$due = (int) $row['date_activity'] + (int) $step['delay_minutes'] * 60;
		if ( $now < $due ) {
			return self::wait( $due );
		}
		if ( $this->cap_hours > 0 && null !== $last_contact && $now < $last_contact + $this->cap_hours * 3600 ) {
			return self::wait( $last_contact + $this->cap_hours * 3600 );
		}
		$kinds = self::kinds( (string) $step['channels'] );
		if ( $this->is_quiet( $now ) ) {
			$kinds = array_values( array_diff( $kinds, self::LOUD ) );
			if ( array() === $kinds ) {
				return self::wait( $this->quiet_ends( $now ) );
			}
		}

		return array(
			'action' => 'send',
			'step'   => $step,
			'kinds'  => $kinds,
		);
	}

	/**
	 * Whether a moment falls in the quiet hours.
	 *
	 * @param int $time Unix time.
	 */
	public function is_quiet( int $time ): bool {
		if ( $this->quiet_start === $this->quiet_end ) {
			return false;
		}
		$hour = (int) ( new DateTimeImmutable( '@' . $time ) )->setTimezone( $this->tz )->format( 'G' );

		return $this->quiet_start < $this->quiet_end
			? $hour >= $this->quiet_start && $hour < $this->quiet_end
			: $hour >= $this->quiet_start || $hour < $this->quiet_end;
	}

	/**
	 * Kinds of a step's channel list, known ones only, first mention kept.
	 *
	 * @param string $channels Comma list (push,sms,email).
	 * @return string[]
	 */
	public static function kinds( string $channels ): array {
		$kinds = array_map( 'trim', explode( ',', $channels ) );

		return array_values( array_unique( array_intersect( $kinds, self::KINDS ) ) );
	}

	/**
	 * First active step after the last one done.
	 *
	 * @param array<int,array<string,mixed>> $steps     Steps.
	 * @param int                            $reminders Position of the last step done.
	 * @return array<string,mixed>|null
	 */
	private static function next_step( array $steps, int $reminders ): ?array {
		usort( $steps, static fn( array $a, array $b ): int => (int) $a['position'] <=> (int) $b['position'] );
		foreach ( $steps as $step ) {
			if ( (int) $step['position'] > $reminders && 1 === (int) $step['active'] ) {
				return $step;
			}
		}

		return null;
	}

	/**
	 * Next end of the quiet hours after a moment.
	 *
	 * @param int $time Unix time.
	 */
	private function quiet_ends( int $time ): int {
		$local = ( new DateTimeImmutable( '@' . $time ) )->setTimezone( $this->tz );
		$end   = $local->setTime( $this->quiet_end, 0 );

		return ( $end > $local ? $end : $end->modify( '+1 day' ) )->getTimestamp();
	}

	/**
	 * Wait decision.
	 *
	 * @param int $until Unix time.
	 * @return array{action:string,until:int}
	 */
	private static function wait( int $until ): array {
		return array(
			'action' => 'wait',
			'until'  => $until,
		);
	}
}
