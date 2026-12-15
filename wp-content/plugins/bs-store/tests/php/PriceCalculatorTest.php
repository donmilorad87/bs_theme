<?php
/**
 * Tests for PriceCalculator. Every expected number is worked out by hand from thirty bees' Product::priceCalculation():
 * base or fixed price → currency → combination → tax → specific-price discount → group discount → eco-tax → rounding.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Money;
use BlazingSun\Store\Service\PriceCalculator;
use BlazingSun\Store\Service\PriceContext;
use BlazingSun\Store\Service\PriceResult;
use PHPUnit\Framework\TestCase;

final class PriceCalculatorTest extends TestCase {

	/**
	 * Product 10 at 100 without tax, 20 % tax, plus changes.
	 *
	 * @param array<string,mixed> $changes Columns to change.
	 */
	private function product( array $changes = array() ): array {
		return $changes + array(
			'id_product'       => 10,
			'price'            => 100,
			'ecotax'           => 0,
			'unit_price_ratio' => 0,
			'tax_rate'         => 20.0,
			'ecotax_tax_rate'  => 0.0,
		);
	}

	/**
	 * Specific price for everyone, plus changes.
	 *
	 * @param array<string,mixed> $changes Columns to change.
	 */
	private function specific( array $changes = array() ): array {
		return $changes + array(
			'id_specific_price'      => 1,
			'id_specific_price_rule' => 0,
			'id_cart'                => 0,
			'id_product'             => 10,
			'id_shop'                => 0,
			'id_currency'            => 0,
			'id_country'             => 0,
			'id_group'               => 0,
			'id_customer'            => 0,
			'id_product_attribute'   => 0,
			'price'                  => -1,
			'from_quantity'          => 1,
			'reduction'              => 0,
			'reduction_tax'          => 1,
			'reduction_type'         => 'percentage',
			'from'                   => null,
			'to'                     => null,
		);
	}

	/**
	 * Context in the default currency 1.
	 *
	 * @param array<string,mixed> $changes Named constructor arguments to change.
	 */
	private function context( array $changes = array() ): PriceContext {
		return new PriceContext(
			...( $changes + array(
				'id_currency'      => 1,
				'default_currency' => 1,
				'now'              => '2026-12-08 12:00:00',
			) )
		);
	}

	/**
	 * Runs the calculator.
	 *
	 * @param array<string,mixed>            $product     Product.
	 * @param array<int,array<string,mixed>> $specific    Candidate specific prices.
	 * @param PriceContext|null              $context     Context.
	 * @param array<string,mixed>|null       $combination Combination.
	 */
	private function price( array $product, array $specific = array(), ?PriceContext $context = null, ?array $combination = null ): PriceResult {
		return ( new PriceCalculator() )->calculate( $product, $combination, $specific, 1, $context ?? $this->context() );
	}

	public function testBasePriceWithAndWithoutTax(): void {
		$result = $this->price( $this->product() );
		$this->assertSame( 100.0, $result->price_excl );
		$this->assertSame( 120.0, $result->price_incl );
		$this->assertSame( 120.0, $result->price() );
		$this->assertNull( $result->specific_price );
		$this->assertSame( 0.0, $result->reduction_incl );
		$this->assertSame( 20.0, $result->tax_rate );
	}

	public function testGroupThatSeesPricesWithoutTax(): void {
		$this->assertSame( 100.0, $this->price( $this->product(), array(), $this->context( array( 'price_display_method' => PriceContext::DISPLAY_TAX_EXCL ) ) )->price() );
	}

	public function testStoreWithoutTaxShowsTheSamePriceTwice(): void {
		$this->assertSame( 100.0, $this->price( $this->product(), array(), $this->context( array( 'use_tax' => false ) ) )->price_incl );
	}

	public function testOtherCurrencyConvertsBeforeTax(): void {
		// 100 × 1.5 = 150; × 1.2 = 180.
		$result = $this->price(
			$this->product(),
			array(),
			$this->context(
				array(
					'id_currency'     => 2,
					'conversion_rate' => 1.5,
				)
			)
		);
		$this->assertSame( 150.0, $result->price_excl );
		$this->assertSame( 180.0, $result->price_incl );
	}

	public function testCombinationImpactIsAddedBeforeTax(): void {
		// 100 + 10 = 110; × 1.2 = 132.
		$result = $this->price(
			$this->product(),
			array(),
			null,
			array(
				'id_product_attribute' => 4,
				'price'                => 10,
				'ecotax'               => 0,
				'unit_price_impact'    => 0,
			)
		);
		$this->assertSame( 110.0, $result->price_excl );
		$this->assertSame( 132.0, $result->price_incl );
	}

	public function testFixedPriceKeepsTheCombinationImpactUnlessItIsForThatCombination(): void {
		$combination = array(
			'id_product_attribute' => 4,
			'price'                => 10,
			'ecotax'               => 0,
			'unit_price_impact'    => 0,
		);
		// Fixed 80 for the whole product: 80 + 10 = 90, × 1.2 = 108.
		$whole = $this->price( $this->product(), array( $this->specific( array( 'price' => 80 ) ) ), null, $combination );
		$this->assertSame( 90.0, $whole->price_excl );
		$this->assertSame( 108.0, $whole->price_incl );
		$this->assertSame( 90.0, $whole->without_reduction_excl );
		// Fixed 80 for combination 4 only: 80, × 1.2 = 96.
		$own = $this->price(
			$this->product(),
			array(
				$this->specific(
					array(
						'price'                => 80,
						'id_product_attribute' => 4,
					)
				),
			),
			null,
			$combination
		);
		$this->assertSame( 80.0, $own->price_excl );
		$this->assertSame( 96.0, $own->price_incl );
	}

	public function testFixedPriceInItsOwnCurrencyIsNotConverted(): void {
		$context = $this->context(
			array(
				'id_currency'     => 2,
				'conversion_rate' => 2.0,
			)
		);
		// Fixed 50 in currency 2: 50, × 1.2 = 60.
		$this->assertSame(
			60.0,
			$this->price(
				$this->product(),
				array(
					$this->specific(
						array(
							'price'       => 50,
							'id_currency' => 2,
						)
					),
				),
				$context
			)->price_incl
		);
		// Fixed 50 in the default currency: 50 × 2 = 100, × 1.2 = 120.
		$this->assertSame( 120.0, $this->price( $this->product(), array( $this->specific( array( 'price' => 50 ) ) ), $context )->price_incl );
	}

	public function testPercentageDiscountIsTakenFromThePriceWithOrWithoutTax(): void {
		// reduction 0.1 = 10 %: 100 − 10 = 90; 120 − 12 = 108.
		$result = $this->price( $this->product(), array( $this->specific( array( 'reduction' => 0.1 ) ) ) );
		$this->assertSame( 90.0, $result->price_excl );
		$this->assertSame( 108.0, $result->price_incl );
		$this->assertSame( 10.0, $result->reduction_excl );
		$this->assertSame( 12.0, $result->reduction_incl );
		$this->assertSame( 100.0, $result->without_reduction_excl );
		$this->assertSame( 120.0, $result->without_reduction_incl );
		$this->assertSame( 1, $result->specific_price['id_specific_price'] );
	}

	public function testAmountDiscountWithTax(): void {
		// 12 with tax: 120 − 12 = 108; without tax 12 / 1.2 = 10, 100 − 10 = 90.
		$result = $this->price(
			$this->product(),
			array(
				$this->specific(
					array(
						'reduction_type' => 'amount',
						'reduction'      => 12,
					)
				),
			)
		);
		$this->assertSame( 108.0, $result->price_incl );
		$this->assertSame( 90.0, $result->price_excl );
		$this->assertSame( 12.0, $result->reduction_incl );
		$this->assertSame( 10.0, $result->reduction_excl );
	}

	public function testAmountDiscountWithoutTax(): void {
		// 10 without tax: 100 − 10 = 90; with tax 10 × 1.2 = 12, 120 − 12 = 108.
		$result = $this->price(
			$this->product(),
			array(
				$this->specific(
					array(
						'reduction_type' => 'amount',
						'reduction'      => 10,
						'reduction_tax'  => 0,
					)
				),
			)
		);
		$this->assertSame( 90.0, $result->price_excl );
		$this->assertSame( 108.0, $result->price_incl );
	}

	public function testAmountDiscountIsConvertedOnlyWhenItIsInTheDefaultCurrency(): void {
		$product = $this->product( array( 'tax_rate' => 0.0 ) );
		$context = $this->context(
			array(
				'id_currency'     => 2,
				'conversion_rate' => 2.0,
			)
		);
		// 100 × 2 = 200; discount 10 × 2 = 20 → 180.
		$this->assertSame(
			180.0,
			$this->price(
				$product,
				array(
					$this->specific(
						array(
							'reduction_type' => 'amount',
							'reduction'      => 10,
						)
					),
				),
				$context
			)->price_incl
		);
		// Discount already in currency 2: 200 − 10 = 190.
		$this->assertSame(
			190.0,
			$this->price(
				$product,
				array(
					$this->specific(
						array(
							'reduction_type' => 'amount',
							'reduction'      => 10,
							'id_currency'    => 2,
						)
					),
				),
				$context
			)->price_incl
		);
	}

	public function testGroupDiscountComesOnTopOfTheSpecificPrice(): void {
		// 10 % specific: 100 → 90; 10 % group: 90 → 81. With tax 120 → 108 → 97.2.
		$result = $this->price( $this->product(), array( $this->specific( array( 'reduction' => 0.1 ) ) ), $this->context( array( 'group_reduction' => 10.0 ) ) );
		$this->assertSame( 81.0, $result->price_excl );
		$this->assertSame( 97.2, $result->price_incl );
		// The specific-price discount does not include the group discount; the price without it does.
		$this->assertSame( 10.0, $result->reduction_excl );
		$this->assertSame( 90.0, $result->without_reduction_excl );
	}

	public function testCategoryDiscountReplacesTheGroupDiscount(): void {
		$context = $this->context( array( 'group_reduction' => 10.0 ) );
		$this->assertSame( 80.0, $this->price( $this->product( array( 'category_reduction' => 20.0 ) ), array(), $context )->price_excl );
		// A category discount of 0 still wins: thirty bees only falls back to the group when no category row exists.
		$this->assertSame( 100.0, $this->price( $this->product( array( 'category_reduction' => 0.0 ) ), array(), $context )->price_excl );
	}

	public function testEcotaxIsAddedAfterTheDiscountsWithItsOwnTax(): void {
		$product = $this->product(
			array(
				'ecotax'          => 5,
				'ecotax_tax_rate' => 20.0,
			)
		);
		$on      = $this->context( array( 'use_ecotax' => true ) );
		// 10 %: 90 + 5 = 95; 108 + 5 × 1.2 = 114.
		$result = $this->price( $product, array( $this->specific( array( 'reduction' => 0.1 ) ) ), $on );
		$this->assertSame( 95.0, $result->price_excl );
		$this->assertSame( 114.0, $result->price_incl );
		$this->assertSame( 5.0, $result->ecotax_excl );
		$this->assertSame( 6.0, $result->ecotax_incl );
		// A combination's own eco-tax replaces the product's: 100 + 3 = 103.
		$this->assertSame(
			103.0,
			$this->price(
				$product,
				array(),
				$on,
				array(
					'id_product_attribute' => 4,
					'price'                => 0,
					'ecotax'               => 3,
					'unit_price_impact'    => 0,
				)
			)->price_excl
		);
		// Switched off: no eco-tax at all.
		$this->assertSame( 100.0, $this->price( $product )->price_excl );
	}

	public function testRoundingFollowsModeAndPrecision(): void {
		$product = $this->product(
			array(
				'price'    => 10.005,
				'tax_rate' => 0.0,
			)
		);
		$this->assertSame( 10.01, $this->price( $product )->price_excl );
		$this->assertSame( 10.0, $this->price( $product, array(), $this->context( array( 'round_mode' => Money::ROUND_DOWN ) ) )->price_excl );
		$this->assertSame( 10.0, $this->price( $product, array(), $this->context( array( 'precision' => 0 ) ) )->price_excl );
		$this->assertSame( 10.005, $this->price( $product, array(), $this->context( array( 'precision' => 6 ) ) )->price_excl );
		// 19.99 × 1.2 = 23.988 → 23.99.
		$this->assertSame( 23.99, $this->price( $this->product( array( 'price' => 19.99 ) ) )->price_incl );
	}

	public function testPriceNeverGoesBelowZero(): void {
		$result = $this->price(
			$this->product(),
			array(
				$this->specific(
					array(
						'price'          => 5,
						'reduction_type' => 'amount',
						'reduction'      => 10,
						'reduction_tax'  => 0,
					)
				),
			)
		);
		$this->assertSame( 0.0, $result->price_excl );
		$this->assertSame( 0.0, $result->price_incl );
	}

	public function testUnitPriceDividesTheFinalPriceByTheRatio(): void {
		$product = $this->product( array( 'unit_price_ratio' => 2 ) );
		$result  = $this->price( $product );
		$this->assertSame( 50.0, $result->unit_price_excl );
		$this->assertSame( 60.0, $result->unit_price_incl );
		// Combination unit impact 5 without tax: 50 + 5 = 55; 60 + 6 = 66.
		$combined = $this->price(
			$product,
			array(),
			null,
			array(
				'id_product_attribute' => 4,
				'price'                => 0,
				'ecotax'               => 0,
				'unit_price_impact'    => 5,
			)
		);
		$this->assertSame( 55.0, $combined->unit_price_excl );
		$this->assertSame( 66.0, $combined->unit_price_incl );
		$this->assertSame( 0.0, $this->price( $this->product() )->unit_price_incl );
	}

	public function testQuantityPicksTheQuantityDiscount(): void {
		$rows   = array(
			$this->specific(
				array(
					'from_quantity' => 10,
					'reduction'     => 0.2,
				)
			),
		);
		$single = ( new PriceCalculator() )->calculate( $this->product(), null, $rows, 1, $this->context() );
		$many   = ( new PriceCalculator() )->calculate( $this->product(), null, $rows, 10, $this->context() );
		$this->assertSame( 100.0, $single->price_excl );
		$this->assertSame( 80.0, $many->price_excl );
	}
}
