<?php
/**
 * Tests of Service\Scheduler: which reminder is due, delays, quiet hours, the frequency cap and the channel order.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Tests;

use BlazingSun\StoreRecovery\Service\Scheduler;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class SchedulerTest extends TestCase {

	private DateTimeZone $tz;

	protected function setUp(): void {
		$this->tz = new DateTimeZone( 'Europe/Belgrade' );
	}

	private function at( string $local ): int {
		return ( new DateTimeImmutable( $local, $this->tz ) )->getTimestamp();
	}

	private static function steps(): array {
		return array(
			array(
				'position'      => 1,
				'active'        => 1,
				'delay_minutes' => 60,
				'channels'      => 'push,email',
			),
			array(
				'position'      => 2,
				'active'        => 1,
				'delay_minutes' => 1440,
				'channels'      => 'sms,email',
			),
			array(
				'position'      => 3,
				'active'        => 1,
				'delay_minutes' => 4320,
				'channels'      => 'push,sms',
			),
		);
	}

	private function scheduler( int $cap_hours = 24 ): Scheduler {
		return new Scheduler( $this->tz, 21, 9, $cap_hours );
	}

	private function row( string $activity, int $reminders = 0 ): array {
		return array(
			'date_activity' => $this->at( $activity ),
			'reminders'     => $reminders,
		);
	}

	public function test_first_step_waits_for_its_delay_then_sends_in_order(): void {
		$row  = $this->row( '2026-12-10 10:00' );
		$wait = $this->scheduler()->decide( $row, self::steps(), $this->at( '2026-12-10 10:30' ), null );
		$this->assertSame( 'wait', $wait['action'] );
		$this->assertSame( $this->at( '2026-12-10 11:00' ), $wait['until'] );
		$send = $this->scheduler()->decide( $row, self::steps(), $this->at( '2026-12-10 11:00' ), null );
		$this->assertSame( 'send', $send['action'] );
		$this->assertSame( 1, $send['step']['position'] );
		$this->assertSame( array( 'push', 'email' ), $send['kinds'] );
	}

	public function test_later_steps_count_from_the_last_activity(): void {
		$send = $this->scheduler()->decide( $this->row( '2026-12-10 10:00', 1 ), self::steps(), $this->at( '2026-12-11 10:00' ), null );
		$this->assertSame( 2, $send['step']['position'] );
		$this->assertSame( array( 'sms', 'email' ), $send['kinds'] );
	}

	public function test_inactive_steps_are_skipped_and_the_end_is_done(): void {
		$steps              = self::steps();
		$steps[1]['active'] = 0;
		$send               = $this->scheduler()->decide( $this->row( '2026-12-01 10:00', 1 ), $steps, $this->at( '2026-12-10 12:00' ), null );
		$this->assertSame( 3, $send['step']['position'] );
		$this->assertSame( 'done', $this->scheduler()->decide( $this->row( '2026-12-01 10:00', 3 ), self::steps(), $this->at( '2026-12-10 12:00' ), null )['action'] );
		$this->assertSame( 'done', $this->scheduler()->decide( $this->row( '2026-12-01 10:00' ), array(), $this->at( '2026-12-10 12:00' ), null )['action'] );
	}

	public function test_quiet_hours_drop_sms_and_push_but_keep_email(): void {
		$send = $this->scheduler()->decide( $this->row( '2026-12-09 22:00', 1 ), self::steps(), $this->at( '2026-12-10 23:30' ), null );
		$this->assertSame( 'send', $send['action'] );
		$this->assertSame( array( 'email' ), $send['kinds'] );
	}

	public function test_a_step_with_only_sms_and_push_waits_for_the_morning(): void {
		$wait = $this->scheduler()->decide( $this->row( '2026-12-01 22:00', 2 ), self::steps(), $this->at( '2026-12-10 02:15' ), null );
		$this->assertSame( 'wait', $wait['action'] );
		$this->assertSame( $this->at( '2026-12-10 09:00' ), $wait['until'] );
		$evening = $this->scheduler()->decide( $this->row( '2026-12-01 22:00', 2 ), self::steps(), $this->at( '2026-12-10 21:00' ), null );
		$this->assertSame( $this->at( '2026-12-11 09:00' ), $evening['until'], 'quiet from 21:00 to 9:00 the next day' );
	}

	public function test_quiet_hours_inside_one_day_and_none(): void {
		$day = new Scheduler( $this->tz, 12, 14, 0 );
		$this->assertTrue( $day->is_quiet( $this->at( '2026-12-10 13:00' ) ) );
		$this->assertFalse( $day->is_quiet( $this->at( '2026-12-10 14:00' ) ) );
		$this->assertFalse( ( new Scheduler( $this->tz, 0, 0, 0 ) )->is_quiet( $this->at( '2026-12-10 03:00' ) ), 'same start and end = no quiet hours' );
	}

	public function test_one_reminder_per_contact_within_the_cap(): void {
		$last = $this->at( '2026-12-10 08:00' );
		$wait = $this->scheduler()->decide( $this->row( '2026-12-10 09:00' ), self::steps(), $this->at( '2026-12-10 12:00' ), $last );
		$this->assertSame( 'wait', $wait['action'] );
		$this->assertSame( $this->at( '2026-12-11 08:00' ), $wait['until'] );
		$free = $this->scheduler( 0 )->decide( $this->row( '2026-12-10 09:00' ), self::steps(), $this->at( '2026-12-10 12:00' ), $last );
		$this->assertSame( 'send', $free['action'], 'cap 0 = no cap' );
	}

	public function test_channels_are_cleaned_and_kept_in_order(): void {
		$this->assertSame( array( 'sms', 'push', 'email' ), Scheduler::kinds( ' sms, push ,email,fax,sms' ) );
		$this->assertSame( array(), Scheduler::kinds( '' ) );
	}
}
