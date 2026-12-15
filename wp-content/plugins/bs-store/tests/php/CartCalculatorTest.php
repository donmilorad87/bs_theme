<?php
/**
 * Cart totals: rounding modes, shipping, gift wrapping, discounts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CartCalculator;
use BlazingSun\Store\Service\PriceContext;
use BlazingSun\Store\Service\PriceResult;
use PHPUnit\Framework\TestCase;

final class CartCalculatorTest extends TestCase {

	/**
	 * A cart line.
	 *
	 * @param float               $excl     Unit price without tax.
	 * @param float               $incl     Unit price with tax.
	 * @param int                 $quantity Quantity.
	 * @param array<string,mixed> $extra    Other keys.
	 * @return array<string,mixed>
	 */
	private function line( float $excl, float $incl, int $quantity, array $extra = array() ): array {
		return $extra + array(
			'price'    => new PriceResult( $excl, $incl, $excl, $incl, 0.0, 0.0, null, 0.0, 0.0, 0.0, 0.0, 20.0, PriceContext::DISPLAY_TAX_INCL ),
			'quantity' => $quantity,
		);
	}

	/**
	 * Calculator with the usual settings, changed by $settings.
	 *
	 * @param array<string,mixed> $settings Overrides.
	 */
	private function calculator( array $settings = array() ): CartCalculator {
		return new CartCalculator( $settings + array( 'shipping_tax_rate' => 20.0 ) );
	}

	public function test_products_shipping_and_tax_add_up(): void {
		$totals = $this->calculator()->totals( array( $this->line( 10.0, 12.0, 2 ) ), 5.0 );

		$this->assertSame( 20.0, $totals['products_excl'] );
		$this->assertSame( 24.0, $totals['products_incl'] );
		$this->assertSame( 5.0, $totals['shipping_excl'] );
		$this->assertSame( 6.0, $totals['shipping_incl'] );
		$this->assertSame( 25.0, $totals['paid_excl'] );
		$this->assertSame( 30.0, $totals['paid_incl'] );
		$this->assertSame( 5.0, $totals['tax'] );
		$this->assertFalse( $totals['is_virtual'] );
	}

	public function test_round_per_item_per_line_and_on_the_total_give_thirty_bees_results(): void {
		$lines = array( $this->line( 1.004, 1.2048, 3 ), $this->line( 1.004, 1.2048, 3 ) );

		$item  = $this->calculator( array( 'round_type' => CartCalculator::ROUND_ITEM ) )->totals( $lines, 0.0 );
		$line  = $this->calculator( array( 'round_type' => CartCalculator::ROUND_LINE ) )->totals( $lines, 0.0 );
		$total = $this->calculator( array( 'round_type' => CartCalculator::ROUND_TOTAL ) )->totals( $lines, 0.0 );

		$this->assertSame( 7.2, $item['products_incl'] );
		$this->assertSame( 7.22, $line['products_incl'] );
		$this->assertSame( 7.23, $total['products_incl'] );
	}

	public function test_tax_excluded_display_rounds_the_price_without_tax(): void {
		$calculator = $this->calculator(
			array(
				'display_tax_incl' => false,
				'round_type'       => CartCalculator::ROUND_ITEM,
			)
		);
		$totals     = $calculator->totals( array( $this->line( 1.004, 1.2048, 3 ) ), 0.0 );

		$this->assertSame( 3.0, $totals['products_excl'] );
		$this->assertSame( 3.6, $totals['products_incl'] );
	}

	public function test_round_mode_is_used(): void {
		$totals = $this->calculator( array( 'round_mode' => 0 ) )->totals( array( $this->line( 1.001, 1.2012, 1 ) ), 0.0 );

		$this->assertSame( 1.21, $totals['products_incl'] );
	}

	public function test_discount_never_exceeds_the_products_and_total_never_goes_below_zero(): void {
		$discounts = array(
			array(
				'name'           => 'Big',
				'value_tax_excl' => 50.0,
				'value_tax_incl' => 60.0,
				'free_shipping'  => false,
			),
		);
		$totals    = $this->calculator()->totals( array( $this->line( 10.0, 12.0, 2 ) ), 5.0, $discounts );

		$this->assertSame( 24.0, $totals['discounts_incl'] );
		$this->assertSame( 20.0, $totals['discounts_excl'] );
		$this->assertSame( 6.0, $totals['paid_incl'] );
		$this->assertSame( 1.0, $totals['tax'] );
	}

	public function test_free_shipping_discount_takes_off_the_shipping(): void {
		$discounts = array(
			array(
				'name'           => 'Ten off, free delivery',
				'value_tax_excl' => 5.0,
				'value_tax_incl' => 6.0,
				'free_shipping'  => true,
			),
		);
		$totals    = $this->calculator()->totals( array( $this->line( 10.0, 12.0, 2 ) ), 5.0, $discounts );

		$this->assertSame( 12.0, $totals['discounts_incl'] );
		$this->assertSame( 6.0, $totals['shipping_incl'] );
		$this->assertSame( 18.0, $totals['paid_incl'] );
		$this->assertTrue( $totals['free_shipping'] );
	}

	public function test_virtual_cart_has_no_shipping(): void {
		$totals = $this->calculator()->totals( array( $this->line( 10.0, 12.0, 1, array( 'is_virtual' => true ) ) ), 5.0 );

		$this->assertTrue( $totals['is_virtual'] );
		$this->assertSame( 0.0, $totals['shipping_incl'] );
		$this->assertSame( 12.0, $totals['paid_incl'] );
	}

	public function test_empty_cart_costs_nothing_and_is_not_virtual(): void {
		$totals = $this->calculator()->totals( array(), 5.0 );

		$this->assertSame( 0.0, $totals['paid_incl'] );
		$this->assertFalse( $totals['is_virtual'] );
	}

	public function test_gift_wrapping_is_added_with_its_tax(): void {
		$calculator = $this->calculator(
			array(
				'wrapping_price'    => 2.5,
				'wrapping_tax_rate' => 20.0,
			)
		);
		$totals     = $calculator->totals( array( $this->line( 10.0, 12.0, 1 ) ), 0.0, array(), true );

		$this->assertSame( 2.5, $totals['wrapping_excl'] );
		$this->assertSame( 3.0, $totals['wrapping_incl'] );
		$this->assertSame( 15.0, $totals['paid_incl'] );
		$this->assertSame( 0.0, $this->calculator( array( 'wrapping_price' => 2.5 ) )->totals( array( $this->line( 10.0, 12.0, 1 ) ), 0.0 )['wrapping_incl'] );
	}

	public function test_weight_and_shipping_input(): void {
		$lines      = array(
			$this->line(
				10.0,
				12.0,
				2,
				array(
					'weight'                   => 1.5,
					'width'                    => 10,
					'height'                   => 5,
					'depth'                    => 2,
					'additional_shipping_cost' => 1.0,
				)
			),
			$this->line( 5.0, 6.0, 1, array( 'is_virtual' => true ) ),
		);
		$calculator = $this->calculator();

		$this->assertSame( 3.0, $calculator->totals( $lines, 0.0 )['weight'] );
		$input = $calculator->shipping_input( $lines );
		$this->assertSame( 3.0, $input['weight'] );
		// As thirty bees (ONLY_PHYSICAL_PRODUCTS_WITHOUT_SHIPPING): physical products only, before any discount.
		$this->assertSame( 24.0, $input['total'] );
		$this->assertSame( 2.0, $input['additional_shipping'] );
		$this->assertCount( 1, $input['products'] );
		$this->assertSame( 10.0, (float) $input['products'][0]['width'] );
	}

	public function test_line_total_follows_the_display_method(): void {
		$line = $this->calculator()->line_total( $this->line( 10.0, 12.0, 3 )['price'], 3 );

		$this->assertSame( 30.0, $line['excl'] );
		$this->assertSame( 36.0, $line['incl'] );
	}
}
