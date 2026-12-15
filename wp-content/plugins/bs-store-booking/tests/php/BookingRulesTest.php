<?php
/**
 * Tests for the pure booking rules: opening-hours text, units of a price, order status follow-up, customer cancelling,
 * the request's start time and the hold check that stands in for the stock.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Tests;

use BlazingSun\StoreBooking\Service\BookingRules;
use BlazingSun\StoreBooking\Service\BookingService;
use BlazingSun\StoreBooking\Service\Hours;
use PHPUnit\Framework\TestCase;

final class BookingRulesTest extends TestCase {

	public function testHoursAreReadFromText(): void {
		$this->assertSame( array( array( '09:00', '12:00' ), array( '13:00', '17:30' ) ), Hours::parse( '09:00-12:00, 13:00 - 17:30' ) );
		$this->assertSame( array( array( '08:00', '24:00' ) ), Hours::parse( '8:00-24:00' ) );
		$this->assertSame( array(), Hours::parse( '  ' ) );
		$this->assertNull( Hours::parse( '12:00-09:00' ), 'end before start' );
		$this->assertNull( Hours::parse( '09:00-25:00' ) );
		$this->assertNull( Hours::parse( '24:00-24:00' ) );
		$this->assertNull( Hours::parse( '9-17' ) );
		$this->assertNull( Hours::parse( '09:00-12:00; drop table' ) );
		$this->assertSame( '09:00-12:00, 13:00-17:30', Hours::format( Hours::parse( '09:00-12:00,13:00-17:30' ) ) );
	}

	public function testUnitsOfThePrice(): void {
		$this->assertSame( 1, BookingRules::units( BookingRules::PER_BOOKING, 150, 15 ) );
		$this->assertSame( 2, BookingRules::units( BookingRules::PER_HOUR, 120, 15 ) );
		$this->assertSame( 3, BookingRules::units( BookingRules::PER_HOUR, 150, 15 ), 'a started hour counts' );
		$this->assertSame( 10, BookingRules::units( BookingRules::PER_SLOT, 150, 15 ) );
		$this->assertSame( 1, BookingRules::units( BookingRules::PER_SLOT, 10, 0 ), 'no step: the booking is one slot' );
		$this->assertSame( 1, BookingRules::units( 'nonsense', 120, 15 ) );
	}

	public function testOrderStatusFollowUp(): void {
		$cancelling = array( 5, 6, 7 );
		$this->assertSame( BookingRules::CANCELLED, BookingRules::status_for_order_state( 6, $cancelling ) );
		$this->assertSame( BookingRules::CONFIRMED, BookingRules::status_for_order_state( 13, $cancelling ) );
	}

	public function testCustomersCancelUntilTheSetNumberOfHoursBefore(): void {
		$start = 1_000_000;
		$this->assertFalse( BookingRules::customer_may_cancel( $start, $start - 100 * 3600, 0 ), '0 hours: customers cannot cancel' );
		$this->assertTrue( BookingRules::customer_may_cancel( $start, $start - 24 * 3600, 24 ) );
		$this->assertFalse( BookingRules::customer_may_cancel( $start, $start - 24 * 3600 + 1, 24 ) );
	}

	public function testTheStartTimeOfARequest(): void {
		$this->assertSame( 1797238800, BookingRules::parse_start( '2026-12-14T10:00:00+01:00' ) );
		$this->assertSame( 1797238800, BookingRules::parse_start( '2026-12-14T09:00:00Z' ) );
		$this->assertNull( BookingRules::parse_start( '2026-12-14 10:00' ), 'an offset is required: local times are ambiguous on the fall-back day' );
		$this->assertNull( BookingRules::parse_start( 'tomorrow' ) );
		$this->assertNull( BookingRules::parse_start( '2026-02-30T10:00:00Z' ) );
	}

	public function testTheCartQuantityMustMatchTheHeldBookings(): void {
		// Held 2 + 1 units: the line must hold exactly 3; a plain add (no booking) or a changed quantity is refused.
		$this->assertTrue( BookingRules::quantity_matches( 3, 3 ) );
		$this->assertFalse( BookingRules::quantity_matches( 4, 3 ) );
		$this->assertFalse( BookingRules::quantity_matches( 1, 0 ) );
	}

	public function testOnlyTheOwnerCancelsAnOrderOfBookingsInTime(): void {
		$now      = 1_000_000;
		$bookings = array(
			array(
				'id_customer' => 4,
				'status'      => BookingRules::CONFIRMED,
				'start'       => $now + 48 * 3600,
			),
		);
		$this->assertTrue( BookingRules::order_cancellable( $bookings, 4, true, $now, 24 ) );
		$this->assertFalse( BookingRules::order_cancellable( $bookings, 5, true, $now, 24 ), 'another customer' );
		$this->assertFalse( BookingRules::order_cancellable( $bookings, 0, true, $now, 24 ), 'a visitor' );
		$this->assertFalse( BookingRules::order_cancellable( $bookings, 4, false, $now, 24 ), 'the order also has other products' );
		$this->assertFalse( BookingRules::order_cancellable( $bookings, 4, true, $now, 72 ), 'too late' );
		$this->assertFalse( BookingRules::order_cancellable( array(), 4, true, $now, 24 ) );
		$bookings[0]['status'] = BookingRules::CANCELLED;
		$this->assertFalse( BookingRules::order_cancellable( $bookings, 4, true, $now, 24 ), 'already cancelled' );
	}

	public function testAHeldTimeMustBeOneOfTheOfferedStartsAndLengths(): void {
		$rules  = array(
			'duration_min' => 60,
			'duration_max' => 180,
			'step'         => 30,
		);
		$starts = array(
			array(
				'start' => 1000,
				'max'   => 120,
			),
		);
		$this->assertTrue( BookingService::offered( $starts, 1000, 120, $rules ) );
		$this->assertTrue( BookingService::offered( $starts, 1000, 90, $rules ) );
		$this->assertFalse( BookingService::offered( $starts, 1000, 150, $rules ), 'longer than free' );
		$this->assertFalse( BookingService::offered( $starts, 1000, 75, $rules ), 'not a step' );
		$this->assertFalse( BookingService::offered( $starts, 1000, 30, $rules ), 'shorter than the shortest' );
		$this->assertFalse( BookingService::offered( $starts, 1060, 60, $rules ), 'not a free start' );
	}
}
