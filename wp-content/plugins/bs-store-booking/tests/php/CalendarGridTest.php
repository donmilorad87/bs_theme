<?php
/**
 * Tests for CalendarGrid: the days of each calendar view and the previous / next links.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Tests;

use BlazingSun\StoreBooking\Controller\BookingApiController;
use BlazingSun\StoreBooking\Service\CalendarGrid;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class CalendarGridTest extends TestCase {

	public function testRanges(): void {
		// December 2026 starts on a Tuesday and ends on a Thursday.
		$this->assertSame( array( '2026-11-30', '2027-01-03' ), CalendarGrid::range( 'month', '2026-12-14' ) );
		$this->assertSame( array( '2026-12-14', '2026-12-20' ), CalendarGrid::range( 'week', '2026-12-17' ) );
		$this->assertSame( array( '2026-12-14', '2026-12-20' ), CalendarGrid::range( 'week', '2026-12-20' ), 'Sunday ends the week' );
		$this->assertSame( array( '2026-12-17', '2026-12-17' ), CalendarGrid::range( 'day', '2026-12-17' ) );
		$this->assertCount( 35, CalendarGrid::days( ...CalendarGrid::range( 'month', '2026-12-14' ) ) );
	}

	public function testShift(): void {
		$this->assertSame( '2027-01-01', CalendarGrid::shift( 'month', '2026-12-31', 1 ), 'no skipping February-style overflow' );
		$this->assertSame( '2026-11-01', CalendarGrid::shift( 'month', '2026-12-31', -1 ) );
		$this->assertSame( '2026-12-10', CalendarGrid::shift( 'week', '2026-12-17', -1 ) );
		$this->assertSame( '2026-12-18', CalendarGrid::shift( 'day', '2026-12-17', 1 ) );
	}

	public function testAddressValuesAreChecked(): void {
		$this->assertSame( array( 'month', '2026-12-09' ), CalendarGrid::normalise( 'year', '2026-02-30', '2026-12-09' ) );
		$this->assertSame( array( 'day', '2026-12-17' ), CalendarGrid::normalise( 'day', '2026-12-17', '2026-12-09' ) );
	}

	public function testAvailabilityRangeOfTheApi(): void {
		$tz = new DateTimeZone( 'Europe/Belgrade' );
		$this->assertSame( array( '2026-12-14', '2026-12-27' ), BookingApiController::range( '2026-12-14', '', $tz ) );
		$this->assertSame( array( '2026-12-14', '2026-12-14' ), BookingApiController::range( '2026-12-14', '2026-12-14', $tz ) );
		$this->assertNull( BookingApiController::range( '2026-12-14', '2026-12-13', $tz ), 'not in order' );
		$this->assertNull( BookingApiController::range( '2026-12-01', '2027-02-01', $tz ), 'too long' );
	}
}
