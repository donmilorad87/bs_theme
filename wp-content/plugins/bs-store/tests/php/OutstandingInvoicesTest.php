<?php
/**
 * Tests for the outstanding amounts of B2B customers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\OutstandingInvoices;
use PHPUnit\Framework\TestCase;

final class OutstandingInvoicesTest extends TestCase {

	public function testOwedIsTotalMinusPaidNeverBelowZero(): void {
		$this->assertSame( 25.5, OutstandingInvoices::owed( 100.0, 74.5, 2 ) );
		$this->assertSame( 0.0, OutstandingInvoices::owed( 100.0, 120.0, 2 ) );
		$this->assertSame( 0.0, OutstandingInvoices::owed( 100.0, 99.999, 2 ) );
	}

	public function testOwedIsSummedPerCustomer(): void {
		$rows = array(
			array(
				'id_customer' => 3,
				'total'       => 100.0,
				'paid'        => 40.0,
			),
			array(
				'id_customer' => 3,
				'total'       => 50.0,
				'paid'        => 0.0,
			),
			array(
				'id_customer' => 7,
				'total'       => 20.0,
				'paid'        => 20.0,
			),
		);
		$this->assertSame(
			array(
				3 => 110.0,
				7 => 0.0,
			),
			OutstandingInvoices::by_customer( $rows, 2 )
		);
	}

	public function testOwedInAnotherCurrencyIsConvertedToTheDefaultOne(): void {
		$rows = array(
			array(
				'id_customer'     => 3,
				'total'           => 100.0,
				'paid'            => 0.0,
				'conversion_rate' => 1.0,
			),
			// 50 in a currency worth twice less: 25 in the default currency.
			array(
				'id_customer'     => 3,
				'total'           => 50.0,
				'paid'            => 0.0,
				'conversion_rate' => 2.0,
			),
		);
		$this->assertSame( array( 3 => 125.0 ), OutstandingInvoices::by_customer( $rows, 2 ) );
	}

	public function testOverTheAllowedAmount(): void {
		$this->assertTrue( OutstandingInvoices::over_limit( 110.0, 100.0 ) );
		$this->assertFalse( OutstandingInvoices::over_limit( 100.0, 100.0 ) );
		// No allowed amount set: anything owed is over it.
		$this->assertTrue( OutstandingInvoices::over_limit( 0.01, 0.0 ) );
		$this->assertFalse( OutstandingInvoices::over_limit( 0.0, 0.0 ) );
	}
}
