<?php
/**
 * Tests for SlotFinder: free start times worked out by hand for opening hours, buffers, capacity, lead time,
 * booking window, exceptions, owner blocks and the two daylight-saving days of Europe/Belgrade.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Tests;

use BlazingSun\StoreBooking\Service\SlotFinder;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class SlotFinderTest extends TestCase {

	private const TZ = 'Europe/Belgrade';

	/** Monday 2026-12-14. */
	private const MONDAY = '2026-12-14';

	public function testEveryStepOfTheOpeningHoursOnAnEmptyDay(): void {
		$days = $this->find( array( 'step' => 30 ), array(), '2026-12-13 00:00' );
		// 09:00 … 15:00 every 30 minutes; a 2-hour booking must end by 17:00.
		$this->assertSame( array( '09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00' ), array_keys( $this->times( $days[ self::MONDAY ] ) ) );
		$this->assertSame( array(), $days['2026-12-13'], 'Sunday has no opening hours' );
	}

	public function testBuffersMayReachOutsideTheOpeningHours(): void {
		$times = $this->times( $this->find( array(), array(), '2026-12-13 00:00' )[ self::MONDAY ] );
		$this->assertArrayHasKey( '09:00', $times, 'buffer before at 08:45 is outside the hours: allowed' );
		$this->assertArrayHasKey( '15:00', $times, 'buffer after until 17:15 is outside the hours: allowed' );
		$this->assertArrayNotHasKey( '15:15', $times, 'the booking itself must end by 17:00' );
	}

	public function testABookingBlocksItsBuffersAndTheNextStartIsRightAfterTheBufferAfter(): void {
		// Booked 10:00–12:00 with 15 / 15 minutes: 09:45–12:15 is taken.
		$taken = array( $this->booking( '10:00', '12:00' ) );
		$times = $this->times( $this->find( array(), $taken, '2026-12-13 00:00' )[ self::MONDAY ] );
		$this->assertSame( array( '12:15', '12:30', '12:45', '13:00', '13:15', '13:30', '13:45', '14:00', '14:15', '14:30', '14:45', '15:00' ), array_keys( $times ) );
	}

	public function testABookingBeforeAnotherMustLeaveTheOtherBufferBeforeFree(): void {
		// Booked 14:00–16:00: a 2-hour booking must end by 13:45 (14:00 minus 15 minutes).
		$times = $this->times( $this->find( array(), array( $this->booking( '14:00', '16:00' ) ), '2026-12-13 00:00' )[ self::MONDAY ] );
		$this->assertArrayHasKey( '11:45', $times );
		$this->assertArrayNotHasKey( '12:00', $times );
		$this->assertSame( '11:45', array_key_last( $times ) );
	}

	public function testCapacityCountsOverlappingBookings(): void {
		$one = array( $this->booking( '10:00', '12:00' ) );
		$two = array( $this->booking( '10:00', '12:00' ), $this->booking( '11:00', '13:00' ) );
		$this->assertArrayHasKey( '10:00', $this->times( $this->find( array( 'capacity' => 2 ), $one, '2026-12-13 00:00' )[ self::MONDAY ] ) );
		$times = $this->times( $this->find( array( 'capacity' => 2 ), $two, '2026-12-13 00:00' )[ self::MONDAY ] );
		$this->assertArrayNotHasKey( '10:00', $times, 'two bookings already overlap 10:00–12:00' );
		$this->assertArrayNotHasKey( '09:00', $times, 'both are running (with their buffers) from 10:45 to 11:00' );
		$this->assertArrayHasKey( '12:15', $times, 'from 12:15 only the second one is running' );
	}

	public function testCapacityLooksAtTheBusiestMomentNotAtTheCount(): void {
		// 09:30–11:30 meets the first (until 10:15) and the second (from 10:45), never both at once.
		$taken = array( $this->booking( '09:00', '10:00' ), $this->booking( '11:00', '12:00' ) );
		$this->assertArrayHasKey( '09:30', $this->times( $this->find( array( 'capacity' => 2 ), $taken, '2026-12-13 00:00' )[ self::MONDAY ] ) );
	}

	public function testAnOwnerBlockTakesEveryPlaceAndKeepsTheBuffersOut(): void {
		$block = array(
			'start'  => $this->ts( self::MONDAY . ' 12:00' ),
			'end'    => $this->ts( self::MONDAY . ' 13:00' ),
			'before' => 0,
			'after'  => 0,
			'block'  => true,
		);
		$times = $this->times(
			$this->find(
				array(
					'duration_min' => 60,
					'duration_max' => 60,
					'capacity'     => 3,
				),
				array( $block ),
				'2026-12-13 00:00'
			)[ self::MONDAY ]
		);
		$this->assertArrayHasKey( '10:45', $times, 'ends 11:45, buffer after ends at the block' );
		$this->assertArrayNotHasKey( '11:00', $times );
		$this->assertArrayNotHasKey( '13:00', $times, 'buffer before would overlap the block' );
		$this->assertArrayHasKey( '13:15', $times );
	}

	public function testLeadTimeAndStepAlignment(): void {
		// Now Monday 09:10, 60 minutes lead time: earliest 10:10, next step from 09:00 in 30-minute steps is 10:30.
		$times = $this->times(
			$this->find(
				array(
					'step' => 30,
					'lead' => 60,
				),
				array(),
				self::MONDAY . ' 09:10'
			)[ self::MONDAY ]
		);
		$this->assertSame( '10:30', array_key_first( $times ) );
	}

	public function testBookingWindow(): void {
		$days = $this->find( array( 'window_days' => 1 ), array(), self::MONDAY . ' 08:00', self::MONDAY, '2026-12-16' );
		$this->assertNotSame( array(), $days[ self::MONDAY ] );
		$this->assertNotSame( array(), $days['2026-12-15'] );
		$this->assertSame( array(), $days['2026-12-16'], 'two days ahead is outside a one-day window' );
	}

	public function testExceptionsCloseADayOrReplaceItsHours(): void {
		$rules = array(
			'exceptions' => array(
				self::MONDAY => array(),
				'2026-12-15' => array( array( '10:00', '12:00' ) ),
			),
		);
		$days  = $this->find( $rules, array(), '2026-12-13 00:00', self::MONDAY, '2026-12-15' );
		$this->assertSame( array(), $days[ self::MONDAY ] );
		$this->assertSame( array( '10:00' => 120 ), $this->times( $days['2026-12-15'] ) );
	}

	public function testRangesAreMergedAndABookingFitsInsideOneRange(): void {
		$rules = array(
			'weekly'       => array( 1 => array( array( '13:00', '17:00' ), array( '09:00', '11:00' ), array( '11:00', '12:00' ) ) ),
			'duration_min' => 180,
			'duration_max' => 180,
			'step'         => 60,
		);
		$times = $this->times( $this->find( $rules, array(), '2026-12-13 00:00' )[ self::MONDAY ] );
		// 09–12 (merged) fits one 3-hour booking at 09:00; 13–17 fits 13:00 and 14:00; nothing spans the lunch break.
		$this->assertSame( array( '09:00', '13:00', '14:00' ), array_keys( $times ) );
	}

	public function testAChosenDurationGivesTheLongestFreeLengthOfEachStart(): void {
		$rules = array(
			'duration_min'  => 60,
			'duration_max'  => 180,
			'step'          => 60,
			'buffer_before' => 0,
			'buffer_after'  => 0,
		);
		$taken = array(
			array(
				'start'  => $this->ts( self::MONDAY . ' 13:00' ),
				'end'    => $this->ts( self::MONDAY . ' 14:00' ),
				'before' => 0,
				'after'  => 0,
			),
		);
		$times = $this->times( $this->find( $rules, $taken, '2026-12-13 00:00' )[ self::MONDAY ] );
		$this->assertSame(
			array(
				'09:00' => 180,
				'10:00' => 180,
				'11:00' => 120,
				'12:00' => 60,
				'14:00' => 180,
				'15:00' => 120,
				'16:00' => 60,
			),
			$times
		);
	}

	public function testSpringForwardDayHasOneHourLess(): void {
		// 2026-03-29 (Sunday): clocks go from 02:00 to 03:00. 01:00–05:00 local is three real hours.
		$rules  = array(
			'weekly'        => array( 7 => array( array( '01:00', '05:00' ) ) ),
			'duration_min'  => 60,
			'duration_max'  => 60,
			'step'          => 60,
			'buffer_before' => 0,
			'buffer_after'  => 0,
		);
		$starts = $this->find( $rules, array(), '2026-03-01 00:00', '2026-03-29', '2026-03-29' )['2026-03-29'];
		$this->assertSame(
			array( '2026-03-29T00:00:00Z', '2026-03-29T01:00:00Z', '2026-03-29T02:00:00Z' ),
			array_map( static fn( array $s ): string => gmdate( 'Y-m-d\TH:i:s\Z', $s['start'] ), $starts )
		);
		$this->assertSame( array( '01:00', '03:00', '04:00' ), array_keys( $this->times( $starts ) ) );
	}

	public function testFallBackDayHasOneHourMore(): void {
		// 2026-10-25 (Sunday): clocks go from 03:00 back to 02:00. 01:00–05:00 local is five real hours.
		$rules  = array(
			'weekly'        => array( 7 => array( array( '01:00', '05:00' ) ) ),
			'duration_min'  => 60,
			'duration_max'  => 60,
			'step'          => 60,
			'buffer_before' => 0,
			'buffer_after'  => 0,
		);
		$starts = $this->find( $rules, array(), '2026-10-01 00:00', '2026-10-25', '2026-10-25' )['2026-10-25'];
		$this->assertCount( 5, $starts );
		$this->assertSame( '2026-10-24T23:00:00Z', gmdate( 'Y-m-d\TH:i:s\Z', $starts[0]['start'] ) );
		$this->assertSame( '2026-10-25T03:00:00Z', gmdate( 'Y-m-d\TH:i:s\Z', $starts[4]['start'] ) );
	}

	public function testExceptionRowsBecomeOneEntryPerDate(): void {
		$rows = array(
			array(
				'date_from' => '2026-12-24',
				'date_to'   => '2026-12-26',
				'closed'    => 1,
				'hours'     => '',
			),
			array(
				'date_from' => '2026-12-31',
				'date_to'   => '0000-00-00',
				'closed'    => 0,
				'hours'     => '10:00-12:00',
			),
			array(
				'date_from' => '2026-12-31',
				'date_to'   => '',
				'closed'    => 0,
				'hours'     => '13:00-14:00',
			),
			array(
				'date_from' => '2026-12-25',
				'date_to'   => '',
				'closed'    => 0,
				'hours'     => '10:00-12:00',
			),
		);
		$map  = SlotFinder::exception_map( $rows, '2026-12-20', '2026-12-31' );
		$this->assertSame( array(), $map['2026-12-24'] );
		$this->assertSame( array(), $map['2026-12-25'], 'closed wins over special hours' );
		$this->assertSame( array(), $map['2026-12-26'] );
		$this->assertSame( array( array( '10:00', '12:00' ), array( '13:00', '14:00' ) ), $map['2026-12-31'] );
		$this->assertArrayNotHasKey( '2026-12-27', $map );
	}

	/**
	 * Runs the finder with the live-test product (weekdays 09–17, 2 hours, buffers 15 / 15, step 15) plus overrides.
	 *
	 * @param array<string,mixed> $rules Overrides.
	 * @param array<int,array>    $taken Taken times.
	 * @param string              $now   Local "Y-m-d H:i".
	 * @param string              $from  First date.
	 * @param string              $to    Last date.
	 * @return array<string,array<int,array{start:int,max:int}>>
	 */
	private function find( array $rules, array $taken, string $now, string $from = '2026-12-13', string $to = self::MONDAY ): array {
		$weekdays = array_fill_keys( range( 1, 5 ), array( array( '09:00', '17:00' ) ) );
		$rules   += array(
			'weekly'        => $weekdays,
			'exceptions'    => array(),
			'duration_min'  => 120,
			'duration_max'  => 120,
			'step'          => 15,
			'buffer_before' => 15,
			'buffer_after'  => 15,
			'capacity'      => 1,
			'lead'          => 0,
			'window_days'   => 0,
		);

		return ( new SlotFinder( new DateTimeZone( self::TZ ) ) )->days( $rules, $taken, $this->ts( $now ), $from, $to );
	}

	/**
	 * A booking of the live-test product on Monday, local times.
	 *
	 * @param string $from "H:i".
	 * @param string $to   "H:i".
	 * @return array{start:int,end:int,before:int,after:int}
	 */
	private function booking( string $from, string $to ): array {
		return array(
			'start'  => $this->ts( self::MONDAY . ' ' . $from ),
			'end'    => $this->ts( self::MONDAY . ' ' . $to ),
			'before' => 15,
			'after'  => 15,
		);
	}

	/**
	 * Local "H:i" of each start => longest free length.
	 *
	 * @param array<int,array{start:int,max:int}> $starts Starts.
	 * @return array<string,int>
	 */
	private function times( array $starts ): array {
		$out = array();
		foreach ( $starts as $start ) {
			$out[ ( new DateTimeImmutable( '@' . $start['start'] ) )->setTimezone( new DateTimeZone( self::TZ ) )->format( 'H:i' ) ] = $start['max'];
		}

		return $out;
	}

	/**
	 * Timestamp of a local time.
	 *
	 * @param string $local "Y-m-d H:i".
	 */
	private function ts( string $local ): int {
		return ( new DateTimeImmutable( $local, new DateTimeZone( self::TZ ) ) )->getTimestamp();
	}
}
