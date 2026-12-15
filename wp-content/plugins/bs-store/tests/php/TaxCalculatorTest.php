<?php
/**
 * Tests for TaxCalculator: which rules of a tax rules group match an address and how their rates combine.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\TaxCalculator;
use PHPUnit\Framework\TestCase;

final class TaxCalculatorTest extends TestCase {

	/**
	 * Builds a rule row.
	 *
	 * @param float  $rate     Tax rate in percent.
	 * @param int    $behavior 0 this tax only, 1 combine, 2 one after another.
	 * @param int    $state    State id, 0 for all.
	 * @param string $from     Postcode from.
	 * @param string $to       Postcode to.
	 * @param int    $country  Country id.
	 */
	private function rule( float $rate, int $behavior = 0, int $state = 0, string $from = '', string $to = '', int $country = 190 ): array {
		return array(
			'id_country'   => $country,
			'id_state'     => $state,
			'zipcode_from' => $from,
			'zipcode_to'   => $to,
			'behavior'     => $behavior,
			'rate'         => $rate,
		);
	}

	public function testNoMatchingRuleMeansNoTax(): void {
		$calculator = new TaxCalculator();

		$this->assertSame( 0.0, $calculator->rate( array( $this->rule( 20.0 ) ), 5, 0, '' ) );
		$this->assertSame( 0.0, $calculator->rate( array(), 190, 0, '' ) );
	}

	public function testCountryRuleApplies(): void {
		$this->assertSame( 20.0, ( new TaxCalculator() )->rate( array( $this->rule( 20.0 ) ), 190, 0, '11000' ) );
	}

	public function testMostSpecificRuleWinsWhenItSaysThisTaxOnly(): void {
		$rules      = array(
			$this->rule( 20.0 ),
			$this->rule( 10.0, 0, 0, '11000', '11999' ),
			$this->rule( 5.0, 0, 7 ),
		);
		$calculator = new TaxCalculator();

		$this->assertSame( 10.0, $calculator->rate( $rules, 190, 0, '11500' ) );
		$this->assertSame( 10.0, $calculator->rate( $rules, 190, 7, '11500' ), 'a postcode range is more specific than a state' );
		$this->assertSame( 5.0, $calculator->rate( $rules, 190, 7, '21000' ) );
		$this->assertSame( 20.0, $calculator->rate( $rules, 190, 3, '21000' ) );
	}

	public function testSinglePostcodeRule(): void {
		$rules = array( $this->rule( 20.0 ), $this->rule( 0.0, 0, 0, '24000' ) );

		$this->assertSame( 0.0, ( new TaxCalculator() )->rate( $rules, 190, 0, '24000' ) );
		$this->assertSame( 20.0, ( new TaxCalculator() )->rate( $rules, 190, 0, '24001' ) );
	}

	public function testCombineAddsTheRates(): void {
		$rules = array( $this->rule( 5.0, 1, 7 ), $this->rule( 8.0 ) );

		$this->assertSame( 13.0, ( new TaxCalculator() )->rate( $rules, 190, 7, '' ) );
	}

	public function testOneAfterAnotherCompounds(): void {
		$rules = array( $this->rule( 10.0, 2, 7 ), $this->rule( 10.0 ) );

		$this->assertEqualsWithDelta( 21.0, ( new TaxCalculator() )->rate( $rules, 190, 7, '' ), 0.000001 );
	}

	public function testAddAndRemoveTax(): void {
		$calculator = new TaxCalculator();

		$this->assertEqualsWithDelta( 120.0, $calculator->add( 100.0, 20.0 ), 0.000001 );
		$this->assertEqualsWithDelta( 100.0, $calculator->remove( 120.0, 20.0 ), 0.000001 );
		$this->assertSame( 50.0, $calculator->add( 50.0, 0.0 ) );
	}
}
