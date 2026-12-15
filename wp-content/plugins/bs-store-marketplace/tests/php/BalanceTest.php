<?php
/**
 * Seller balances: pending until settled, available after, minus payouts.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\StoreMarketplace\Service\Balance;
use PHPUnit\Framework\TestCase;

final class BalanceTest extends TestCase {

	private const NOW = '2026-12-09 12:00:00';

	public function testPendingAvailableAndPaid(): void {
		$parts = array(
			array(
				'earning'     => 99.0,
				'status'      => 'delivered',
				'date_settle' => '2026-12-01 00:00:00',
			),
			array(
				'earning'     => 50.0,
				'status'      => 'shipped',
				'date_settle' => '',
			),
			array(
				'earning'     => 20.0,
				'status'      => 'delivered',
				'date_settle' => '2026-12-20 00:00:00',
			),
			array(
				'earning'     => 0.0,
				'status'      => 'cancelled',
				'date_settle' => '',
			),
		);
		$this->assertSame(
			array(
				'pending'   => 70.0,
				'available' => 59.0,
				'paid'      => 40.0,
				'earned'    => 169.0,
			),
			Balance::compute( $parts, 40.0, self::NOW )
		);
	}

	public function testZeroDateMeansNotSettled(): void {
		$parts = array(
			array(
				'earning'     => 10.0,
				'status'      => 'new',
				'date_settle' => '0000-00-00 00:00:00',
			),
		);
		$this->assertSame( 10.0, Balance::compute( $parts, 0.0, self::NOW )['pending'] );
	}

	public function testCancelledEarningsNeverCount(): void {
		$parts = array(
			array(
				'earning'     => 30.0,
				'status'      => 'cancelled',
				'date_settle' => '2026-11-01 00:00:00',
			),
		);
		$this->assertSame( 0.0, Balance::compute( $parts, 0.0, self::NOW )['available'] );
	}

	public function testAPayoutMayNotExceedTheAvailableBalance(): void {
		$this->assertTrue( Balance::payout_allowed( 59.0, 59.0 ) );
		$this->assertTrue( Balance::payout_allowed( 0.01, 59.0 ) );
		$this->assertFalse( Balance::payout_allowed( 59.01, 59.0 ) );
		$this->assertFalse( Balance::payout_allowed( 0.0, 59.0 ) );
		$this->assertFalse( Balance::payout_allowed( -5.0, 59.0 ) );
	}

	public function testSettleDate(): void {
		$this->assertSame( '2026-12-23 12:00:00', Balance::settle_date( self::NOW, 14 ) );
		$this->assertSame( self::NOW, Balance::settle_date( self::NOW, 0 ) );
	}
}
