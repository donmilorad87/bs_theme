<?php
/**
 * Value of cart rules for a cart. Every expected number is worked out by hand in the comment next to it.
 *
 * Cart used everywhere: product 1 at 10.00 / 12.00 (20 % tax) x 2 = 20.00 / 24.00, in category 4;
 * product 2 combination 11 at 5.00 / 5.50 (10 % tax) x 1 = 5.00 / 5.50, in category 5.
 * Products: 25.00 without tax, 29.50 with tax; average tax rate (29.50 - 25.00) / 25.00 = 0.18.
 * Values follow thirty bees' CartRule::getContextualValue() (round type "per line": each discount rounded to 2 decimals).
 * The cap of all discounts at the products total is CartCalculator's job (thirty bees' Cart::getOrderTotal()).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\CartRule;
use BlazingSun\Store\Service\CartCalculator;
use BlazingSun\Store\Service\CartRuleCalculator;
use BlazingSun\Store\Service\PriceContext;
use BlazingSun\Store\Service\PriceResult;
use PHPUnit\Framework\TestCase;

final class CartRuleCalculatorTest extends TestCase {

	/**
	 * A rule worth nothing, changed by $changes.
	 *
	 * @param array<string,mixed> $changes Overrides.
	 * @return array<string,mixed>
	 */
	private function rule( array $changes = array() ): array {
		return $changes + array(
			'id_cart_rule'           => 1,
			'priority'               => 1,
			'free_shipping'          => 0,
			'reduction_percent'      => 0.0,
			'reduction_amount'       => 0.0,
			'reduction_tax'          => 0,
			'reduction_currency'     => 1,
			'reduction_product'      => CartRule::APPLY_ORDER,
			'gift_product'           => 0,
			'gift_product_attribute' => 0,
			'product_restriction'    => 0,
			'product_groups'         => array(),
		);
	}

	/**
	 * The cart lines described above.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function lines(): array {
		return array(
			array(
				'id_product'           => 1,
				'id_product_attribute' => 0,
				'quantity'             => 2,
				'price_excl'           => 10.0,
				'price_incl'           => 12.0,
				'total_excl'           => 20.0,
				'total_incl'           => 24.0,
				'categories'           => array( 4 ),
				'attributes'           => array(),
				'id_manufacturer'      => 0,
				'id_supplier'          => 0,
			),
			array(
				'id_product'           => 2,
				'id_product_attribute' => 11,
				'quantity'             => 1,
				'price_excl'           => 5.0,
				'price_incl'           => 5.5,
				'total_excl'           => 5.0,
				'total_incl'           => 5.5,
				'categories'           => array( 5 ),
				'attributes'           => array( 21 ),
				'id_manufacturer'      => 0,
				'id_supplier'          => 0,
			),
		);
	}

	/**
	 * Values of some rules for the cart, as [excl, incl] per rule.
	 *
	 * @param array<int,array<string,mixed>> $rules Rules.
	 * @return array<int,array{0:float,1:float}>
	 */
	private function values( array $rules, array $settings = array() ): array {
		$cart = array(
			'id_currency' => 1,
			'rates'       => array(
				1 => 1.0,
				2 => 2.0,
			),
		);
		$out  = array();
		foreach ( ( new CartRuleCalculator( $settings ) )->values( $rules, $this->lines(), $cart ) as $value ) {
			$out[ $value['id_cart_rule'] ] = array( $value['value_tax_excl'], $value['value_tax_incl'] );
		}

		return $out;
	}

	/**
	 * A selection of products in category $category.
	 *
	 * @param int $category Category.
	 * @return array<string,mixed>
	 */
	private function selection( int $category ): array {
		return array(
			'product_restriction' => 1,
			'product_groups'      => array(
				array(
					'quantity' => 1,
					'rules'    => array(
						array(
							'type'   => 'categories',
							'values' => array( $category ),
						),
					),
				),
			),
		);
	}

	public function test_percentage_on_the_whole_order(): void {
		// 25.00 x 10 % = 2.50; 29.50 x 10 % = 2.95.
		$this->assertSame( array( 1 => array( 2.5, 2.95 ) ), $this->values( array( $this->rule( array( 'reduction_percent' => 10.0 ) ) ) ) );
	}

	public function test_percentage_on_one_product(): void {
		// Product 2: 5.00 x 50 % = 2.50; 5.50 x 50 % = 2.75.
		$this->assertSame(
			array( 1 => array( 2.5, 2.75 ) ),
			$this->values(
				array(
					$this->rule(
						array(
							'reduction_percent' => 50.0,
							'reduction_product' => 2,
						)
					),
				)
			)
		);
	}

	public function test_percentage_on_the_cheapest_product_of_the_selection(): void {
		// Both categories selected; the cheapest unit is product 2 (5.00 / 5.50), 100 % of one unit.
		$rule = $this->rule(
			array(
				'reduction_percent' => 100.0,
				'reduction_product' => CartRule::APPLY_CHEAPEST,
			)
		);
		$rule = array(
			'product_groups'      => array(
				array(
					'quantity' => 1,
					'rules'    => array(
						array(
							'type'   => 'categories',
							'values' => array( 4, 5 ),
						),
					),
				),
			),
			'product_restriction' => 1,
		) + $rule;
		$this->assertSame( array( 1 => array( 5.0, 5.5 ) ), $this->values( array( $rule ) ) );
		// Only category 4 selected: one unit of product 1 at 10.00 / 12.00, 50 % = 5.00 / 6.00.
		$rule = $this->selection( 4 ) + $this->rule(
			array(
				'reduction_percent' => 50.0,
				'reduction_product' => CartRule::APPLY_CHEAPEST,
			)
		);
		$this->assertSame( array( 1 => array( 5.0, 6.0 ) ), $this->values( array( $rule ) ) );
	}

	public function test_percentage_on_the_selected_products(): void {
		// Category 4 = product 1 line: 20.00 x 10 % = 2.00; 24.00 x 10 % = 2.40.
		$rule = $this->selection( 4 ) + $this->rule(
			array(
				'reduction_percent' => 10.0,
				'reduction_product' => CartRule::APPLY_SELECTED,
			)
		);
		$this->assertSame( array( 1 => array( 2.0, 2.4 ) ), $this->values( array( $rule ) ) );
	}

	public function test_amount_with_tax_on_the_order(): void {
		// 10.00 with tax; average rate 29.50 / 25.00 = 1.18; without tax 10 / 1.18 = 8.4746 -> 8.47.
		$this->assertSame(
			array( 1 => array( 8.47, 10.0 ) ),
			$this->values(
				array(
					$this->rule(
						array(
							'reduction_amount' => 10.0,
							'reduction_tax'    => 1,
						)
					),
				)
			)
		);
	}

	public function test_amount_without_tax_on_the_order(): void {
		// 10.00 without tax; with tax 10 x 1.18 = 11.80.
		$this->assertSame( array( 1 => array( 10.0, 11.8 ) ), $this->values( array( $this->rule( array( 'reduction_amount' => 10.0 ) ) ) ) );
	}

	public function test_amount_is_capped_at_what_it_applies_to(): void {
		// 50.00 with tax on a 29.50 order: 29.50, and 25.00 without tax.
		$this->assertSame(
			array( 1 => array( 25.0, 29.5 ) ),
			$this->values(
				array(
					$this->rule(
						array(
							'reduction_amount' => 50.0,
							'reduction_tax'    => 1,
						)
					),
				)
			)
		);
		// 8.00 without tax on product 2: thirty bees caps an amount with the same tax treatment at the whole cart
		// (min(8, 25.00) = 8.00) and converts it with the product's own rate for the other one (8 x 1.10 = 8.80).
		$this->assertSame(
			array( 1 => array( 8.0, 8.8 ) ),
			$this->values(
				array(
					$this->rule(
						array(
							'reduction_amount'  => 8.0,
							'reduction_product' => 2,
						)
					),
				)
			)
		);
		// 2.00 without tax on product 2: 2.00 and 2.20.
		$this->assertSame(
			array( 1 => array( 2.0, 2.2 ) ),
			$this->values(
				array(
					$this->rule(
						array(
							'reduction_amount'  => 2.0,
							'reduction_product' => 2,
						)
					),
				)
			)
		);
	}

	public function test_amount_in_another_currency(): void {
		// 10.00 in a currency worth 2 per unit of the cart's currency = 5.00 without tax; 5 x 1.18 = 5.90 with tax.
		$this->assertSame(
			array( 1 => array( 5.0, 5.9 ) ),
			$this->values(
				array(
					$this->rule(
						array(
							'reduction_amount'   => 10.0,
							'reduction_currency' => 2,
						)
					),
				)
			)
		);
	}

	public function test_percentage_on_the_order_ignores_earlier_rules(): void {
		$amount  = $this->rule(
			array(
				'id_cart_rule'     => 5,
				'priority'         => 1,
				'reduction_amount' => 20.0,
			)
		);
		$percent = $this->rule(
			array(
				'id_cart_rule'      => 6,
				'priority'          => 2,
				'reduction_percent' => 50.0,
			)
		);
		// 20.00 / 23.60 (20 x 1.18); the percentage is taken on the whole order: 25.00 x 50 % = 12.50, 29.50 x 50 % = 14.75.
		// Together 32.50 / 38.35, more than the products: CartCalculator caps the total at 25.00 / 29.50.
		$this->assertSame(
			array(
				5 => array( 20.0, 23.6 ),
				6 => array( 12.5, 14.75 ),
			),
			$this->values( array( $percent, $amount ) )
		);
		$discounts = ( new CartRuleCalculator() )->values( array( $percent, $amount ), $this->lines(), array( 'id_currency' => 1 ) );
		$lines     = array(
			array(
				'price'    => new PriceResult( 10.0, 12.0, 10.0, 12.0, 0.0, 0.0, null, 0.0, 0.0, 0.0, 0.0, 20.0, PriceContext::DISPLAY_TAX_INCL ),
				'quantity' => 2,
			),
			array(
				'price'    => new PriceResult( 5.0, 5.5, 5.0, 5.5, 0.0, 0.0, null, 0.0, 0.0, 0.0, 0.0, 10.0, PriceContext::DISPLAY_TAX_INCL ),
				'quantity' => 1,
			),
		);
		$totals    = ( new CartCalculator() )->totals( $lines, 0.0, $discounts );
		$this->assertSame( array( 25.0, 29.5 ), array( $totals['discounts_excl'], $totals['discounts_incl'] ) );
	}

	public function test_an_amount_is_capped_by_the_amounts_before_it(): void {
		$first  = $this->rule(
			array(
				'id_cart_rule'     => 5,
				'priority'         => 1,
				'reduction_amount' => 20.0,
			)
		);
		$second = $this->rule(
			array(
				'id_cart_rule'     => 6,
				'priority'         => 2,
				'reduction_amount' => 20.0,
			)
		);
		// Second: min(20, 25.00 - 20.00) = 5.00; with tax min(20 x 1.18 = 23.60, 29.50 - 23.60 = 5.90) = 5.90.
		$this->assertSame(
			array(
				5 => array( 20.0, 23.6 ),
				6 => array( 5.0, 5.9 ),
			),
			$this->values( array( $second, $first ) )
		);
		// A percentage before an amount does not lower its cap (it has no reduction_amount): 12.50 then 20.00.
		$this->assertSame(
			array(
				6 => array( 12.5, 14.75 ),
				5 => array( 20.0, 23.6 ),
			),
			$this->values(
				array(
					array( 'priority' => 3 ) + $first,
					array(
						'reduction_amount'  => 0.0,
						'reduction_percent' => 50.0,
					) + $second,
				)
			)
		);
	}

	public function test_maximum_discount(): void {
		// 50 % = 12.50 / 14.75; at most 10.00 without tax, which is 10 x 1.18 = 11.80 with tax.
		$rule = $this->rule(
			array(
				'reduction_percent'      => 50.0,
				'reduction_max'          => 10.0,
				'reduction_max_tax'      => 0,
				'reduction_max_currency' => 1,
			)
		);
		$this->assertSame( array( 1 => array( 10.0, 11.8 ) ), $this->values( array( $rule ) ) );
		// At most 10.00 with tax: 10 / 1.18 = 8.474576 -> 8.47 without tax.
		$this->assertSame( array( 1 => array( 8.47, 10.0 ) ), $this->values( array( array( 'reduction_max_tax' => 1 ) + $rule ) ) );
		// At most 10.00 in a currency worth 2: 5.00 / 5.90.
		$this->assertSame( array( 1 => array( 5.0, 5.9 ) ), $this->values( array( array( 'reduction_max_currency' => 2 ) + $rule ) ) );
	}

	public function test_round_type_on_the_total_keeps_six_decimals(): void {
		// 10.00 with tax -> 10 / 1.18 = 8.474576 (thirty bees rounds to its database precision only).
		$rule = $this->rule(
			array(
				'reduction_amount' => 10.0,
				'reduction_tax'    => 1,
			)
		);
		$this->assertSame( array( 1 => array( 8.474576, 10.0 ) ), $this->values( array( $rule ), array( 'round_type' => 3 ) ) );
	}

	public function test_free_gift_costs_nothing_and_is_not_discounted_again(): void {
		$gift    = $this->rule(
			array(
				'id_cart_rule'           => 3,
				'gift_product'           => 2,
				'gift_product_attribute' => 11,
			)
		);
		$percent = $this->rule(
			array(
				'id_cart_rule'      => 4,
				'priority'          => 2,
				'reduction_percent' => 10.0,
			)
		);
		// The gift is worth one unit of product 2: 5.00 / 5.50. 10 % of the rest: 20.00 -> 2.00, 24.00 -> 2.40.
		$this->assertSame(
			array(
				3 => array( 5.0, 5.5 ),
				4 => array( 2.0, 2.4 ),
			),
			$this->values( array( $gift, $percent ) )
		);
	}

	public function test_free_shipping_has_no_value_of_its_own(): void {
		$values = ( new CartRuleCalculator() )->values( array( $this->rule( array( 'free_shipping' => 1 ) ) ), $this->lines(), array( 'id_currency' => 1 ) );
		$this->assertSame( 0.0, $values[0]['value_tax_excl'] );
		$this->assertTrue( $values[0]['free_shipping'] );
	}

	public function test_remainder_of_a_partly_used_voucher(): void {
		$calculator = new CartRuleCalculator();
		// thirty bees: (vouchers before + this voucher's full value) - products of the order.
		// 50.00 voucher on 29.50 of products: 20.50 left.
		$this->assertSame( 20.5, $calculator->remainder( 50.0, 0.0, 29.5, 0.0, false ) );
		// 10.00 used by an earlier voucher: 50 + 10 - 29.50 = 30.50.
		$this->assertSame( 30.5, $calculator->remainder( 50.0, 10.0, 29.5, 0.0, false ) );
		// Free shipping (6.00) is part of the voucher's value and taken back out when the rest covers it: 50 + 6 - 29.50 - 6 = 20.50.
		$this->assertSame( 20.5, $calculator->remainder( 50.0, 0.0, 29.5, 6.0, true ) );
		// When the rest does not cover the shipping it stays: 25 + 6 - 29.50 = 1.50.
		$this->assertSame( 1.5, $calculator->remainder( 25.0, 0.0, 29.5, 6.0, true ) );
		// Fully used: nothing.
		$this->assertSame( 0.0, $calculator->remainder( 10.0, 0.0, 29.5, 0.0, false ) );
	}

	public function test_empty_cart_gives_nothing(): void {
		$values = ( new CartRuleCalculator() )->values( array( $this->rule( array( 'reduction_amount' => 10.0 ) ) ), array(), array( 'id_currency' => 1 ) );
		$this->assertSame( array( 0.0, 0.0 ), array( $values[0]['value_tax_excl'], $values[0]['value_tax_incl'] ) );
	}
}
