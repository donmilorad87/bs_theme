<?php
/**
 * Tests for SpecificPriceResolver: which specific price applies, in the order thirty bees picks it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\PriceContext;
use BlazingSun\Store\Service\SpecificPriceResolver;
use PHPUnit\Framework\TestCase;

final class SpecificPriceResolverTest extends TestCase {

	private const NOW = '2026-12-08 12:00:00';

	/**
	 * A specific price row of product 10 that applies to everyone, with some columns changed.
	 *
	 * @param int                 $id      Row id.
	 * @param array<string,mixed> $changes Columns to change.
	 */
	private function row( int $id, array $changes = array() ): array {
		return $changes + array(
			'id_specific_price'      => $id,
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
			'reduction'              => 0.1,
			'reduction_tax'          => 1,
			'reduction_type'         => 'percentage',
			'from'                   => '0000-00-00 00:00:00',
			'to'                     => '0000-00-00 00:00:00',
		);
	}

	/**
	 * Context: shop 1, currency 2, country 190, group 3, customer 5.
	 *
	 * @param array<string,mixed> $changes Named constructor arguments to change.
	 */
	private function context( array $changes = array() ): PriceContext {
		return new PriceContext(
			...( $changes + array(
				'id_shop'     => 1,
				'id_currency' => 2,
				'id_country'  => 190,
				'id_group'    => 3,
				'id_customer' => 5,
				'now'         => self::NOW,
			) )
		);
	}

	/**
	 * Id of the row resolve() picks, 0 for none.
	 *
	 * @param array<int,array<string,mixed>> $rows     Candidate rows.
	 * @param int                            $quantity Quantity.
	 * @param PriceContext|null              $context  Context.
	 * @param int                            $id_pa    Combination.
	 * @param string                         $priority Product's own priority order.
	 */
	private function pick( array $rows, int $quantity = 1, ?PriceContext $context = null, int $id_pa = 0, string $priority = '' ): int {
		$row = ( new SpecificPriceResolver() )->resolve( $rows, 10, $id_pa, $quantity, $context ?? $this->context(), $priority );

		return null === $row ? 0 : (int) $row['id_specific_price'];
	}

	public function testNoRowsMeansNoSpecificPrice(): void {
		$this->assertSame( 0, $this->pick( array() ) );
	}

	public function testRowsForAnotherShopCurrencyCountryGroupCustomerProductOrCombinationAreSkipped(): void {
		foreach ( array( 'id_shop', 'id_currency', 'id_country', 'id_group', 'id_customer', 'id_product', 'id_product_attribute', 'id_cart' ) as $field ) {
			$this->assertSame( 0, $this->pick( array( $this->row( 1, array( $field => 999 ) ) ) ), $field );
		}
	}

	public function testDatesLimitTheRow(): void {
		$this->assertSame( 0, $this->pick( array( $this->row( 1, array( 'from' => '2026-12-09 00:00:00' ) ) ) ) );
		$this->assertSame( 0, $this->pick( array( $this->row( 1, array( 'to' => '2026-12-08 11:59:59' ) ) ) ) );
		$this->assertSame(
			1,
			$this->pick(
				array(
					$this->row(
						1,
						array(
							'from' => '2026-12-08 12:00:00',
							'to'   => '2026-12-31 00:00:00',
						)
					),
				)
			)
		);
		// An unset date is stored as NULL or as zeros.
		$this->assertSame(
			1,
			$this->pick(
				array(
					$this->row(
						1,
						array(
							'from' => null,
							'to'   => '',
						)
					),
				)
			)
		);
	}

	public function testFromQuantityNeedsThatQuantityAndTheHighestReachedWins(): void {
		$rows = array( $this->row( 1 ), $this->row( 2, array( 'from_quantity' => 5 ) ), $this->row( 3, array( 'from_quantity' => 10 ) ) );
		$this->assertSame( 1, $this->pick( $rows, 4 ) );
		$this->assertSame( 2, $this->pick( $rows, 5 ) );
		$this->assertSame( 3, $this->pick( $rows, 50 ) );
	}

	public function testCartQuantityCountsWhenDiscountsAreNotPerCombination(): void {
		$rows = array( $this->row( 1 ), $this->row( 2, array( 'from_quantity' => 5 ) ) );
		$cart = $this->context(
			array(
				'id_cart'       => 7,
				'cart_quantity' => 6,
			)
		);
		$this->assertSame( 2, $this->pick( $rows, 1, $cart ) );

		$per_combination = $this->context(
			array(
				'id_cart'                     => 7,
				'cart_quantity'               => 6,
				'qty_discount_on_combination' => true,
			)
		);
		$this->assertSame( 1, $this->pick( $rows, 1, $per_combination ) );
	}

	public function testCartRowBeatsCombinationRowBeatsQuantityBeatsManualBeatsRule(): void {
		$context = $this->context( array( 'id_cart' => 7 ) );
		$this->assertSame( 2, $this->pick( array( $this->row( 1, array( 'id_product_attribute' => 4 ) ), $this->row( 2, array( 'id_cart' => 7 ) ) ), 1, $context, 4 ) );
		$this->assertSame( 1, $this->pick( array( $this->row( 1, array( 'id_product_attribute' => 4 ) ), $this->row( 2, array( 'from_quantity' => 2 ) ) ), 2, $context, 4 ) );
		$this->assertSame( 2, $this->pick( array( $this->row( 1 ), $this->row( 2, array( 'from_quantity' => 2 ) ) ), 2 ) );
		$this->assertSame( 2, $this->pick( array( $this->row( 1, array( 'id_specific_price_rule' => 3 ) ), $this->row( 2 ) ) ) );
	}

	public function testDefaultPrioritiesPreferShopOverCurrencyOverCountryOverGroup(): void {
		// Scores with the default order: customer 32, shop 16, currency 8, country 4, group 2.
		$group   = $this->row( 1, array( 'id_group' => 3 ) );
		$country = $this->row( 2, array( 'id_country' => 190 ) );
		$shop    = $this->row( 3, array( 'id_shop' => 1 ) );
		$this->assertSame( 2, $this->pick( array( $group, $country ) ) );
		$this->assertSame( 3, $this->pick( array( $group, $country, $shop ) ) );
		// Country + group (4 + 2) beat currency (8)? No: 6 < 8.
		$this->assertSame(
			4,
			$this->pick(
				array(
					$this->row( 4, array( 'id_currency' => 2 ) ),
					$this->row(
						5,
						array(
							'id_country' => 190,
							'id_group'   => 3,
						)
					),
				)
			)
		);
		$this->assertSame( 6, $this->pick( array( $shop, $this->row( 6, array( 'id_customer' => 5 ) ) ) ) );
	}

	public function testProductPriorityChangesTheScore(): void {
		$group = $this->row( 1, array( 'id_group' => 3 ) );
		$shop  = $this->row( 2, array( 'id_shop' => 1 ) );
		$this->assertSame( 2, $this->pick( array( $group, $shop ) ) );
		$this->assertSame( 1, $this->pick( array( $group, $shop ), 1, null, 0, 'id_group;id_shop;id_currency;id_country' ) );
		$this->assertSame( 1, $this->pick( array( $group, $shop ), 1, $this->context( array( 'priorities' => 'id_group;id_shop' ) ) ) );
	}

	public function testLaterEndDateWinsATie(): void {
		$this->assertSame( 2, $this->pick( array( $this->row( 1, array( 'to' => '2027-01-01 00:00:00' ) ), $this->row( 2, array( 'to' => '2027-02-01 00:00:00' ) ) ) ) );
	}

	public function testPrioritiesAreCompletedLikeThirtyBees(): void {
		$this->assertSame(
			array( 'quantity_discount', 'id_customer', 'id_shop', 'id_currency', 'id_country', 'id_group' ),
			SpecificPriceResolver::priorities( 'id_shop;id_currency;id_country;id_group' )
		);
		$this->assertSame(
			array( 'quantity_discount', 'id_customer', 'id_group', 'id_shop', 'id_currency', 'id_country' ),
			SpecificPriceResolver::priorities( 'id_group;nonsense;id_group' )
		);
		$this->assertSame(
			array( 'id_customer', 'quantity_discount', 'id_shop', 'id_currency', 'id_country', 'id_group' ),
			SpecificPriceResolver::priorities( 'id_customer;quantity_discount' )
		);
	}

	public function testQuantityDiscountsYieldToAHigherPriorityPriceOfQuantityOne(): void {
		$rows     = array( $this->row( 1, array( 'id_customer' => 5 ) ), $this->row( 2, array( 'from_quantity' => 10 ) ) );
		$customer = 'id_customer;quantity_discount;id_shop;id_currency;id_country;id_group';
		$this->assertSame( 2, $this->pick( $rows, 10 ) );
		$this->assertSame( 1, $this->pick( $rows, 10, null, 0, $customer ) );
		$this->assertSame( array(), ( new SpecificPriceResolver() )->quantity_discounts( $rows, 10, 0, $this->context(), $customer ) );
	}

	public function testQuantityDiscountTableListsEachStepOnceFromTheLowest(): void {
		$rows  = array(
			$this->row( 1 ),
			$this->row( 2, array( 'from_quantity' => 10 ) ),
			$this->row( 3, array( 'from_quantity' => 5 ) ),
			$this->row(
				4,
				array(
					'from_quantity' => 5,
					'id_group'      => 3,
				)
			),
			$this->row(
				5,
				array(
					'from_quantity'        => 5,
					'id_product_attribute' => 4,
				)
			),
			$this->row(
				6,
				array(
					'from_quantity' => 20,
					'id_cart'       => 7,
				)
			),
		);
		$table = ( new SpecificPriceResolver() )->quantity_discounts( $rows, 10, 0, $this->context( array( 'id_cart' => 7 ) ) );
		$this->assertSame( array( 4, 2 ), array_map( 'intval', array_column( $table, 'id_specific_price' ) ) );

		$all = ( new SpecificPriceResolver() )->quantity_discounts( $rows, 10, null, $this->context() );
		$this->assertSame( array( 4, 5, 2 ), array_map( 'intval', array_column( $all, 'id_specific_price' ) ) );
	}
}
