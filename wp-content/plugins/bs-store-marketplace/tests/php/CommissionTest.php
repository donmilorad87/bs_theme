<?php
/**
 * Commission and earning arithmetic: discounts, shipping, several sellers, rounding, refunds.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\StoreMarketplace\Service\Commission;
use PHPUnit\Framework\TestCase;

final class CommissionTest extends TestCase {

	/**
	 * An order line.
	 */
	private static function line( int $id, int $seller, float $excl, float $incl, float $rate = 10.0 ): array {
		return array(
			'id_order_detail' => $id,
			'id_seller'       => $seller,
			'excl'            => $excl,
			'incl'            => $incl,
			'rate'            => $rate,
		);
	}

	private static function totals( float $discount_excl = 0.0, float $discount_incl = 0.0, float $shipping_incl = 0.0 ): array {
		return array(
			'discount_excl' => $discount_excl,
			'discount_incl' => $discount_incl,
			'shipping_incl' => $shipping_incl,
		);
	}

	public function testOneSellerNoDiscount(): void {
		$parts = Commission::split( array( self::line( 1, 4, 100.0, 120.0 ) ), self::totals(), 2 );
		$this->assertSame( array( 4 ), array_keys( $parts ) );
		$this->assertSame( 10.0, $parts[4]['commission'] );
		$this->assertSame( 110.0, $parts[4]['earning'], 'the seller gets the price with tax less the commission' );
		$this->assertSame( 10.0, $parts[4]['lines'][1]['commission'] );
	}

	public function testDiscountIsSharedOverEveryLineAndTheShopsOwnLinesAreLeftOut(): void {
		$lines = array( self::line( 1, 4, 100.0, 120.0 ), self::line( 2, 5, 100.0, 120.0 ), self::line( 3, 0, 100.0, 120.0 ) );
		$parts = Commission::split( $lines, self::totals( 30.0, 36.0 ), 2 );
		$this->assertSame( array( 4, 5 ), array_keys( $parts ) );
		foreach ( array( 4, 5 ) as $seller ) {
			$this->assertSame( 10.0, $parts[ $seller ]['discount_excl'] );
			$this->assertSame( 12.0, $parts[ $seller ]['discount_incl'] );
			$this->assertSame( 9.0, $parts[ $seller ]['commission'], 'commission on (100 - 10) tax excluded' );
			$this->assertSame( 99.0, $parts[ $seller ]['earning'], '120 - 12 - 9' );
		}
	}

	public function testShippingGoesToTheSellersByTheirShareOfProducts(): void {
		$lines = array( self::line( 1, 4, 100.0, 100.0, 0.0 ), self::line( 2, 5, 200.0, 200.0, 0.0 ) );
		$parts = Commission::split( $lines, self::totals( 0.0, 0.0, 9.0 ), 2 );
		$this->assertSame( 3.0, $parts[4]['shipping_incl'] );
		$this->assertSame( 6.0, $parts[5]['shipping_incl'] );
		$this->assertSame( 103.0, $parts[4]['earning'] );
		$this->assertSame( 206.0, $parts[5]['earning'] );
	}

	public function testShopLinesKeepTheirShareOfShipping(): void {
		$lines = array( self::line( 1, 4, 100.0, 100.0, 0.0 ), self::line( 2, 0, 100.0, 100.0 ) );
		$parts = Commission::split( $lines, self::totals( 0.0, 0.0, 10.0 ), 2 );
		$this->assertSame( 5.0, $parts[4]['shipping_incl'] );
	}

	public function testRoundingKeepsTheSumsExact(): void {
		$lines  = array( self::line( 1, 4, 10.0, 10.0 ), self::line( 2, 4, 10.0, 10.0 ), self::line( 3, 4, 10.0, 10.0 ) );
		$parts  = Commission::split( $lines, self::totals( 10.0, 10.0 ), 2 );
		$shares = array_map( static fn( array $l ): float => $l['discount_excl'], $parts[4]['lines'] );
		sort( $shares );
		$this->assertSame( array( 3.33, 3.33, 3.34 ), $shares );
		$this->assertSame( 10.0, $parts[4]['discount_excl'] );
	}

	public function testSellersRateIsUsedPerLine(): void {
		$parts = Commission::split( array( self::line( 1, 4, 50.0, 60.0, 20.0 ), self::line( 2, 4, 50.0, 60.0, 0.0 ) ), self::totals(), 2 );
		$this->assertSame( 10.0, $parts[4]['commission'] );
		$this->assertSame( 110.0, $parts[4]['earning'] );
	}

	public function testADiscountLargerThanTheLineNeverMakesANegativeCommission(): void {
		$parts = Commission::split( array( self::line( 1, 4, 10.0, 12.0 ) ), self::totals( 15.0, 18.0 ), 2 );
		$this->assertSame( 0.0, $parts[4]['commission'] );
		$this->assertSame( 0.0, $parts[4]['earning'] );
	}

	public function testNoLinesNoParts(): void {
		$this->assertSame( array(), Commission::split( array(), self::totals( 5.0, 6.0, 3.0 ), 2 ) );
	}

	public function testRefundGivesBackTheCommissionOnTheRefundedPart(): void {
		$line   = array(
			'rate'       => 10.0,
			'commission' => 9.0,
			'earning'    => 99.0,
		);
		$refund = Commission::refund( $line, 50.0, 60.0, 2 );
		$this->assertSame( 5.0, $refund['commission'] );
		$this->assertSame( 55.0, $refund['earning'] );
	}

	public function testRefundNeverTakesMoreThanTheLineHolds(): void {
		$line   = array(
			'rate'       => 10.0,
			'commission' => 2.0,
			'earning'    => 20.0,
		);
		$refund = Commission::refund( $line, 100.0, 120.0, 2 );
		$this->assertSame( 2.0, $refund['commission'] );
		$this->assertSame( 20.0, $refund['earning'] );
	}

	public function testShippingRefundFollowsTheSellersShare(): void {
		$this->assertSame( 2.0, Commission::shipping_refund( 4.0, 6.0, 12.0, 2 ) );
		$this->assertSame( 0.0, Commission::shipping_refund( 4.0, 6.0, 0.0, 2 ) );
	}
}
