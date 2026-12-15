<?php
/**
 * Tests for order numbers and order money rules.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\OrderMath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OrderMathTest extends TestCase {

	public function testReferenceIsNineCapitalLetters(): void {
		$this->assertMatchesRegularExpression( '/^[A-Z]{9}$/', OrderMath::reference() );
		$this->assertSame( 'AAAAAAAAA', OrderMath::reference( static fn( int $min, int $max ): int => $min ) );
		$this->assertSame( 'ZZZZZZZZZ', OrderMath::reference( static fn( int $min, int $max ): int => $max ) );
	}

	public function testNextNumberFollowsTheLastOneOrTheStartNumber(): void {
		$this->assertSame( 1, OrderMath::next_number( 0, 0 ) );
		$this->assertSame( 8, OrderMath::next_number( 7, 0 ) );
		$this->assertSame( 1000, OrderMath::next_number( 7, 1000 ) );
		// A start number below what is already used never makes a duplicate.
		$this->assertSame( 1201, OrderMath::next_number( 1200, 1000 ) );
	}

	public function testDocumentNumberHasPrefixAndSixDigits(): void {
		$this->assertSame( '#IN000042', OrderMath::document_number( '#IN', 42 ) );
		$this->assertSame( '1234567', OrderMath::document_number( '', 1234567 ) );
	}

	public function testPaymentMatchesAtTheCurrencyPrecision(): void {
		$this->assertTrue( OrderMath::payment_matches( 10.004, 10.0, 2 ) );
		$this->assertFalse( OrderMath::payment_matches( 10.01, 10.0, 2 ) );
		$this->assertTrue( OrderMath::payment_matches( 1500.4, 1500.0, 0 ) );
		$this->assertFalse( OrderMath::payment_matches( 0.0, 12.5, 2 ) );
	}

	public function testRestToPayNeverGoesBelowZero(): void {
		$this->assertSame( 12.5, OrderMath::rest_to_pay( 20.0, 7.5, 2 ) );
		$this->assertSame( 0.0, OrderMath::rest_to_pay( 20.0, 25.0, 2 ) );
	}

	public function testSplitTaxFromAnAmountWithTax(): void {
		$this->assertSame(
			array(
				'excl' => 100.0,
				'incl' => 120.0,
			),
			OrderMath::split_tax( 120.0, 20.0, 2 )
		);
		$this->assertSame(
			array(
				'excl' => 8.33,
				'incl' => 10.0,
			),
			OrderMath::split_tax( 10.0, 20.0, 2 )
		);
	}

	public function testMinorUnits(): void {
		$this->assertSame( 1099, OrderMath::minor_units( 10.99, 2 ) );
		$this->assertSame( 1500, OrderMath::minor_units( 1500.0, 0 ) );
		$this->assertSame( 10.99, OrderMath::from_minor_units( 1099, 2 ) );
		$this->assertSame( 2001, OrderMath::minor_units( 20.005, 2 ) );
	}

	/**
	 * Two order lines: 3 × 10 / 12 and 1 × 5 / 6, one already refunded once.
	 */
	private static function lines(): array {
		return array(
			11 => array(
				'unit_price_tax_excl'       => 10.0,
				'unit_price_tax_incl'       => 12.0,
				'product_quantity'          => 3,
				'product_quantity_refunded' => 1,
			),
			12 => array(
				'unit_price_tax_excl'       => 5.0,
				'unit_price_tax_incl'       => 6.0,
				'product_quantity'          => 1,
				'product_quantity_refunded' => 0,
			),
		);
	}

	public function testSlipAmountsForLinesAndShipping(): void {
		$slip = OrderMath::slip_amounts( self::lines(), array( 11 => 2 ), 6.0, 20.0, 6.0, 2 );

		$this->assertSame( 20.0, $slip['products_excl'] );
		$this->assertSame( 24.0, $slip['products_incl'] );
		$this->assertSame( 5.0, $slip['shipping_excl'] );
		$this->assertSame( 6.0, $slip['shipping_incl'] );
		$this->assertSame( 30.0, $slip['amount'] );
		$this->assertSame( 2, $slip['lines'][11]['quantity'] );
		$this->assertSame( 24.0, $slip['lines'][11]['total_incl'] );
		$this->assertArrayNotHasKey( 12, $slip['lines'] );
	}

	public function testSlipRefusesMoreThanWasOrderedAndNotRefunded(): void {
		$this->expectException( InvalidArgumentException::class );
		OrderMath::slip_amounts( self::lines(), array( 11 => 3 ), 0.0, 0.0, 0.0, 2 );
	}

	public function testSlipRefusesMoreShippingThanWasPaid(): void {
		$this->expectException( InvalidArgumentException::class );
		OrderMath::slip_amounts( self::lines(), array( 12 => 1 ), 7.0, 20.0, 6.0, 2 );
	}

	public function testSlipRefusesAnUnknownLineOrNothingAtAll(): void {
		$this->expectException( InvalidArgumentException::class );
		OrderMath::slip_amounts( self::lines(), array( 99 => 1 ), 0.0, 0.0, 0.0, 2 );
	}

	public function testEmptySlipIsRefused(): void {
		$this->expectException( InvalidArgumentException::class );
		OrderMath::slip_amounts( self::lines(), array( 11 => 0 ), 0.0, 0.0, 6.0, 2 );
	}

	public function testReturnWindow(): void {
		$this->assertTrue( OrderMath::return_window_open( true, '2026-12-01 10:00:00', '2026-12-08 10:00:00', 14 ) );
		$this->assertFalse( OrderMath::return_window_open( true, '2026-11-01 10:00:00', '2026-12-08 10:00:00', 14 ) );
		$this->assertFalse( OrderMath::return_window_open( false, '2026-12-01 10:00:00', '2026-12-08 10:00:00', 14 ) );
		$this->assertFalse( OrderMath::return_window_open( true, '0000-00-00 00:00:00', '2026-12-08 10:00:00', 14 ) );
		$this->assertFalse( OrderMath::return_window_open( true, '', '2026-12-08 10:00:00', 14 ) );
	}

	public function testDownloadDeadline(): void {
		$this->assertSame( '2026-12-18 10:00:00', OrderMath::download_deadline( '', 10, '2026-12-08 10:00:00' ) );
		$this->assertSame( '2027-01-01 00:00:00', OrderMath::download_deadline( '2027-01-01 00:00:00', 10, '2026-12-08 10:00:00' ) );
		$this->assertSame( '', OrderMath::download_deadline( '0000-00-00 00:00:00', 0, '2026-12-08 10:00:00' ) );
	}

	public function testQuantityStillReturnable(): void {
		$this->assertSame( 2, OrderMath::returnable_quantity( 3, 1, 0 ) );
		$this->assertSame( 0, OrderMath::returnable_quantity( 3, 1, 2 ) );
	}
}
