<?php
/**
 * Tests for Money: rounding modes and price formatting per currency.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase {

	public function testRoundingModes(): void {
		$this->assertSame( 1.13, Money::round( 1.121, 2, Money::ROUND_UP ) );
		$this->assertSame( 1.12, Money::round( 1.129, 2, Money::ROUND_DOWN ) );
		$this->assertSame( 1.13, Money::round( 1.125, 2, Money::ROUND_HALF_UP ) );
		$this->assertSame( 1.12, Money::round( 1.125, 2, Money::ROUND_HALF_DOWN ) );
		$this->assertSame( 1.12, Money::round( 1.125, 2, Money::ROUND_HALF_EVEN ) );
		$this->assertSame( 1.13, Money::round( 1.125, 2, Money::ROUND_HALF_ODD ) );
		$this->assertSame( -1.13, Money::round( -1.125, 2, Money::ROUND_HALF_UP ) );
		$this->assertSame( 2.0, Money::round( 1.5, 0, Money::ROUND_HALF_UP ) );
		$this->assertSame( 1.15, Money::round( 1.15, 2, Money::ROUND_UP ), 'a value that already fits is not pushed up by float noise' );
	}

	/**
	 * Builds a currency row.
	 *
	 * @param int    $format         1–5, see Money::format().
	 * @param string $sign           Symbol.
	 * @param int    $blank          Space between symbol and number.
	 * @param int    $decimals       Whether decimals are shown.
	 * @param int    $decimal_places Number of decimals.
	 */
	private function currency( int $format, string $sign = '€', int $blank = 1, int $decimals = 1, int $decimal_places = 2 ): array {
		return compact( 'format', 'sign', 'blank', 'decimals', 'decimal_places' );
	}

	public function testFormats(): void {
		$this->assertSame( '$1,234.50', Money::format( 1234.5, $this->currency( 1, '$', 0 ) ) );
		$this->assertSame( '1 234,50 €', Money::format( 1234.5, $this->currency( 2 ) ) );
		$this->assertSame( '€ 1.234,50', Money::format( 1234.5, $this->currency( 3 ) ) );
		$this->assertSame( '1,234.50 €', Money::format( 1234.5, $this->currency( 4 ) ) );
		$this->assertSame( "CHF 1'234.50", Money::format( 1234.5, $this->currency( 5, 'CHF' ) ) );
		$this->assertSame( '1 235 din', Money::format( 1234.5, $this->currency( 2, 'din', 1, 0 ) ) );
		$this->assertSame( '-5,00 €', Money::format( -5.0, $this->currency( 2 ) ) );
		$this->assertSame( '$-5.00', Money::format( -5.0, $this->currency( 1, '$', 0 ) ) );
	}

	public function testConversionBetweenCurrencies(): void {
		$this->assertEqualsWithDelta( 11700.0, Money::convert( 100.0, 1.0, 117.0 ), 0.000001 );
		$this->assertEqualsWithDelta( 100.0, Money::convert( 11700.0, 117.0, 1.0 ), 0.000001 );
		$this->assertSame( 100.0, Money::convert( 100.0, 0.0, 1.0 ), 'a broken rate leaves the amount alone' );
	}
}
