<?php
/**
 * Tests for the money rules of editing a placed order: line amounts, voucher amounts and order totals.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\OrderMath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OrderEditMathTest extends TestCase {

	public function testLineAmountsAddTheTaxPerUnitThenMultiply(): void {
		$this->assertSame(
			array(
				'unit_excl'  => 10.0,
				'unit_incl'  => 12.0,
				'total_excl' => 30.0,
				'total_incl' => 36.0,
			),
			OrderMath::line_amounts( 10.0, 20.0, 3, 2 )
		);
		// Rounded per unit at the currency precision, as the order lines store them.
		$line = OrderMath::line_amounts( 9.99, 21.0, 2, 2 );
		$this->assertSame( 12.09, $line['unit_incl'] );
		$this->assertSame( 24.18, $line['total_incl'] );
		$this->assertSame( 19.98, $line['total_excl'] );
		// A currency without decimals.
		$this->assertSame( 1200.0, OrderMath::line_amounts( 1000.0, 20.0, 1, 0 )['unit_incl'] );
		// No tax.
		$this->assertSame( 5.5, OrderMath::line_amounts( 5.5, 0.0, 1, 2 )['total_incl'] );
	}

	public function testLineNeedsAQuantityAndAPrice(): void {
		$this->expectException( InvalidArgumentException::class );
		OrderMath::line_amounts( 10.0, 20.0, 0, 2 );
	}

	public function testLineRefusesANegativePrice(): void {
		$this->expectException( InvalidArgumentException::class );
		OrderMath::line_amounts( -1.0, 20.0, 1, 2 );
	}

	public function testPercentDiscountTakesTheShareOfTheOrderTotal(): void {
		// As thirty bees: a percent of what the order costs now (products, shipping, after earlier discounts).
		$this->assertSame(
			array(
				'excl' => 11.0,
				'incl' => 13.2,
			),
			OrderMath::discount_amounts( 'percent', 10.0, self::pair( 100.0, 120.0 ), self::pair( 110.0, 132.0 ), 2 )
		);
	}

	/**
	 * @return array{excl:float,incl:float}
	 */
	private static function pair( float $excl, float $incl ): array {
		return array(
			'excl' => $excl,
			'incl' => $incl,
		);
	}

	public function testAmountDiscountIsWithTaxAndSplitLikeTheProducts(): void {
		$this->assertSame(
			array(
				'excl' => 5.0,
				'incl' => 6.0,
			),
			OrderMath::discount_amounts( 'amount', 6.0, self::pair( 100.0, 120.0 ), self::pair( 110.0, 132.0 ), 2 )
		);
		// Never more than the products are worth.
		$this->assertSame(
			array(
				'excl' => 100.0,
				'incl' => 120.0,
			),
			OrderMath::discount_amounts( 'amount', 500.0, self::pair( 100.0, 120.0 ), self::pair( 110.0, 132.0 ), 2 )
		);
		// Products without tax: both amounts are the same.
		$this->assertSame( 7.0, OrderMath::discount_amounts( 'amount', 7.0, self::pair( 50.0, 50.0 ), self::pair( 55.0, 55.0 ), 2 )['excl'] );
	}

	public function testDiscountRefusesBadInput(): void {
		foreach ( array( array( 'percent', 0.0 ), array( 'percent', 101.0 ), array( 'amount', 0.0 ), array( 'gift', 5.0 ) ) as $case ) {
			try {
				OrderMath::discount_amounts( $case[0], $case[1], self::pair( 100.0, 120.0 ), self::pair( 110.0, 132.0 ), 2 );
				$this->fail( 'accepted ' . $case[0] . ' ' . $case[1] );
			} catch ( InvalidArgumentException $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
	}

	public function testOrderTotalsAddLinesShippingWrappingAndTakeDiscounts(): void {
		$totals = OrderMath::order_totals(
			array(
				array(
					'total_excl' => 30.0,
					'total_incl' => 36.0,
				),
				array(
					'total_excl' => 10.0,
					'total_incl' => 12.1,
				),
			),
			array(
				'excl' => 5.0,
				'incl' => 6.0,
			),
			array(
				'excl' => 0.0,
				'incl' => 0.0,
			),
			array(
				array(
					'excl' => 4.0,
					'incl' => 4.81,
				),
			),
			2
		);
		$this->assertSame(
			array(
				'products_excl'  => 40.0,
				'products_incl'  => 48.1,
				'discounts_excl' => 4.0,
				'discounts_incl' => 4.81,
				'paid_excl'      => 41.0,
				'paid_incl'      => 49.29,
			),
			$totals
		);
	}

	public function testDiscountsNeverMakeTheTotalNegative(): void {
		$totals = OrderMath::order_totals(
			array(
				array(
					'total_excl' => 10.0,
					'total_incl' => 12.0,
				),
			),
			array(
				'excl' => 0.0,
				'incl' => 0.0,
			),
			array(
				'excl' => 0.0,
				'incl' => 0.0,
			),
			array(
				array(
					'excl' => 50.0,
					'incl' => 60.0,
				),
			),
			2
		);
		$this->assertSame( 10.0, $totals['discounts_excl'] );
		$this->assertSame( 12.0, $totals['discounts_incl'] );
		$this->assertSame( 0.0, $totals['paid_incl'] );
		$this->assertSame( 0.0, $totals['paid_excl'] );
	}
}
