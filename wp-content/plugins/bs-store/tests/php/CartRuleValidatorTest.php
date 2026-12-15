<?php
/**
 * Whether a cart rule may be used for a cart: the thirty bees checks in their order, product selection groups,
 * compatibility with the rules already in the cart.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CartRuleValidator as V;
use PHPUnit\Framework\TestCase;

final class CartRuleValidatorTest extends TestCase {

	/**
	 * A rule without any limit, changed by $changes.
	 *
	 * @param array<string,mixed> $changes Overrides.
	 * @return array<string,mixed>
	 */
	private function rule( array $changes = array() ): array {
		return $changes + array(
			'id_cart_rule'            => 7,
			'name'                    => 'Spring',
			'active'                  => 1,
			'quantity'                => 10,
			'quantity_per_user'       => 1,
			'priority'                => 1,
			'date_from'               => '2026-01-01 00:00:00',
			'date_to'                 => '2026-12-31 23:59:59',
			'id_customer'             => 0,
			'minimum_amount'          => 0.0,
			'minimum_amount_tax'      => 0,
			'minimum_amount_currency' => 1,
			'minimum_amount_shipping' => 0,
			'group_restriction'       => 0,
			'country_restriction'     => 0,
			'carrier_restriction'     => 0,
			'shop_restriction'        => 0,
			'product_restriction'     => 0,
			'cart_rule_restriction'   => 0,
			'gift_product'            => 0,
			'gift_product_attribute'  => 0,
			'groups'                  => array(),
			'countries'               => array(),
			'carriers'                => array(),
			'shops'                   => array(),
			'combinable'              => array(),
			'product_groups'          => array(),
		);
	}

	/**
	 * A cart of a logged-in customer with two lines, changed by $changes.
	 *
	 * @param array<string,mixed> $changes Overrides.
	 * @return array<string,mixed>
	 */
	private function cart( array $changes = array() ): array {
		return $changes + array(
			'feature_active'       => true,
			'now'                  => '2026-06-01 12:00:00',
			'id_customer'          => 3,
			'logged_in'            => true,
			'uses_by_customer'     => 0,
			'group_ids'            => array( 3 ),
			'id_country'           => 8,
			'id_carrier_reference' => 2,
			'id_shop'              => 1,
			'multistore'           => false,
			'id_currency'          => 1,
			'rates'                => array(
				1 => 1.0,
				2 => 2.0,
			),
			'products_excl'        => 25.0,
			'products_incl'        => 29.5,
			'shipping_excl'        => 5.0,
			'shipping_incl'        => 6.0,
			'lines'                => array(
				$this->line( 1, 0, 2, array( 4 ), array(), 6, 9 ),
				$this->line( 2, 11, 1, array( 5 ), array( 21 ), 0, 0 ),
			),
			'in_cart'              => array(),
		);
	}

	/**
	 * A cart line.
	 *
	 * @param int   $id_product   Product.
	 * @param int   $id_attribute Combination.
	 * @param int   $quantity     Quantity.
	 * @param int[] $categories   Categories.
	 * @param int[] $attributes   Attribute values of the combination.
	 * @param int   $manufacturer Brand.
	 * @param int   $supplier     Supplier.
	 * @return array<string,mixed>
	 */
	private function line( int $id_product, int $id_attribute, int $quantity, array $categories, array $attributes, int $manufacturer, int $supplier ): array {
		return array(
			'id_product'           => $id_product,
			'id_product_attribute' => $id_attribute,
			'quantity'             => $quantity,
			'categories'           => $categories,
			'attributes'           => $attributes,
			'id_manufacturer'      => $manufacturer,
			'id_supplier'          => $supplier,
			// Product 1 costs 10.00 / 12.00, product 2 costs 5.00 / 5.50.
			'price_excl'           => 1 === $id_product ? 10.0 : 5.0,
			'price_incl'           => 1 === $id_product ? 12.0 : 5.5,
		);
	}

	public function test_a_rule_without_limits_is_valid(): void {
		$this->assertSame( V::OK, V::check( $this->rule(), $this->cart() )['code'] );
	}

	public function test_state_checks_in_thirty_bees_order(): void {
		$this->assertSame( V::FEATURE_OFF, V::check( $this->rule( array( 'active' => 0 ) ), $this->cart( array( 'feature_active' => false ) ) )['code'] );
		$this->assertSame( V::DISABLED, V::check( $this->rule( array( 'active' => 0 ) ), $this->cart() )['code'] );
		$this->assertSame( V::USED_UP, V::check( $this->rule( array( 'quantity' => 0 ) ), $this->cart() )['code'] );
		$this->assertSame( V::NOT_YET, V::check( $this->rule( array( 'date_from' => '2026-06-02 00:00:00' ) ), $this->cart() )['code'] );
		$this->assertSame( V::EXPIRED, V::check( $this->rule( array( 'date_to' => '2026-06-01 11:59:59' ) ), $this->cart() )['code'] );
		$this->assertSame( V::USER_LIMIT, V::check( $this->rule(), $this->cart( array( 'uses_by_customer' => 1 ) ) )['code'] );
		$this->assertSame( V::OK, V::check( $this->rule( array( 'quantity_per_user' => 2 ) ), $this->cart( array( 'uses_by_customer' => 1 ) ) )['code'] );
		// A visitor has no uses to count.
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(),
				$this->cart(
					array(
						'id_customer'      => 0,
						'uses_by_customer' => 5,
					)
				)
			)['code']
		);
	}

	public function test_dates_that_are_not_set_do_not_limit(): void {
		$rule = $this->rule(
			array(
				'date_from' => '0000-00-00 00:00:00',
				'date_to'   => '',
			)
		);
		$this->assertSame( V::OK, V::check( $rule, $this->cart() )['code'] );
	}

	public function test_group_country_carrier_and_shop_restrictions(): void {
		$cart = $this->cart();
		$this->assertSame(
			V::GROUP,
			V::check(
				$this->rule(
					array(
						'group_restriction' => 1,
						'groups'            => array( 1 ),
					)
				),
				$cart
			)['code']
		);
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(
					array(
						'group_restriction' => 1,
						'groups'            => array( 1, 3 ),
					)
				),
				$cart
			)['code']
		);
		$this->assertSame(
			V::NO_ADDRESS,
			V::check(
				$this->rule(
					array(
						'country_restriction' => 1,
						'countries'           => array( 8 ),
					)
				),
				$this->cart( array( 'id_country' => 0 ) )
			)['code']
		);
		$this->assertSame(
			V::COUNTRY,
			V::check(
				$this->rule(
					array(
						'country_restriction' => 1,
						'countries'           => array( 9 ),
					)
				),
				$cart
			)['code']
		);
		$this->assertSame(
			V::NO_CARRIER,
			V::check(
				$this->rule(
					array(
						'carrier_restriction' => 1,
						'carriers'            => array( 2 ),
					)
				),
				$this->cart( array( 'id_carrier_reference' => 0 ) )
			)['code']
		);
		$this->assertSame(
			V::CARRIER,
			V::check(
				$this->rule(
					array(
						'carrier_restriction' => 1,
						'carriers'            => array( 3 ),
					)
				),
				$cart
			)['code']
		);
		// The carrier is not checked while the customer has not chosen one yet (thirty bees' $checkCarrier).
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(
					array(
						'carrier_restriction' => 1,
						'carriers'            => array( 3 ),
					)
				),
				$cart,
				false,
				false
			)['code']
		);
		// Shops only count with multistore on.
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(
					array(
						'shop_restriction' => 1,
						'shops'            => array( 2 ),
					)
				),
				$cart
			)['code']
		);
		$this->assertSame(
			V::SHOP,
			V::check(
				$this->rule(
					array(
						'shop_restriction' => 1,
						'shops'            => array( 2 ),
					)
				),
				$this->cart( array( 'multistore' => true ) )
			)['code']
		);
	}

	public function test_rule_for_one_customer(): void {
		$rule = $this->rule( array( 'id_customer' => 4 ) );
		$this->assertSame( V::CUSTOMER, V::check( $rule, $this->cart() )['code'] );
		$this->assertSame(
			V::LOG_IN,
			V::check(
				$rule,
				$this->cart(
					array(
						'id_customer' => 0,
						'logged_in'   => false,
					)
				)
			)['code']
		);
		$this->assertSame( V::OK, V::check( $rule, $this->cart( array( 'id_customer' => 4 ) ) )['code'] );
	}

	public function test_minimum_amount_of_the_selected_products_only(): void {
		// Category 4 = product 1: 2 x 10.00 = 20.00 without tax, 2 x 12.00 = 24.00 with tax; shipping is not added.
		$rule = $this->rule(
			array(
				'minimum_amount'                     => 20.0,
				'minimum_amount_shipping'            => 1,
				'minimum_amount_product_restriction' => 1,
				'product_restriction'                => 1,
				'product_groups'                     => array(
					array(
						'quantity' => 1,
						'rules'    => array(
							array(
								'type'   => 'categories',
								'values' => array( 4 ),
							),
						),
					),
				),
			)
		);
		$this->assertSame( V::OK, V::check( $rule, $this->cart() )['code'] );
		$this->assertSame( V::MINIMUM, V::check( array( 'minimum_amount' => 20.01 ) + $rule, $this->cart() )['code'] );
		$this->assertSame(
			V::OK,
			V::check(
				array(
					'minimum_amount'     => 24.0,
					'minimum_amount_tax' => 1,
				) + $rule,
				$this->cart()
			)['code']
		);
		// Without the switch the whole cart counts: 25.00 + 5.00 shipping.
		$this->assertSame(
			V::OK,
			V::check(
				array(
					'minimum_amount'                     => 30.0,
					'minimum_amount_product_restriction' => 0,
				) + $rule,
				$this->cart()
			)['code']
		);
	}

	public function test_minimum_amount_leaves_out_free_gifts_in_the_cart(): void {
		$gift = array(
			'id_cart_rule'           => 9,
			'name'                   => 'Gift',
			'priority'               => 1,
			'cart_rule_restriction'  => 0,
			'gift_product'           => 2,
			'gift_product_attribute' => 11,
		);
		// 25.00 less the gift's 5.00 = 20.00.
		$this->assertSame( V::OK, V::check( $this->rule( array( 'minimum_amount' => 20.0 ) ), $this->cart( array( 'in_cart' => array( $gift ) ) ) )['code'] );
		$this->assertSame( V::MINIMUM, V::check( $this->rule( array( 'minimum_amount' => 20.01 ) ), $this->cart( array( 'in_cart' => array( $gift ) ) ) )['code'] );
	}

	public function test_minimum_amount_with_tax_shipping_and_currency(): void {
		$this->assertSame( V::MINIMUM, V::check( $this->rule( array( 'minimum_amount' => 25.01 ) ), $this->cart() )['code'] );
		$this->assertSame( V::OK, V::check( $this->rule( array( 'minimum_amount' => 25.0 ) ), $this->cart() )['code'] );
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(
					array(
						'minimum_amount'     => 29.5,
						'minimum_amount_tax' => 1,
					)
				),
				$this->cart()
			)['code']
		);
		// 25 + 5 shipping.
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(
					array(
						'minimum_amount'          => 30.0,
						'minimum_amount_shipping' => 1,
					)
				),
				$this->cart()
			)['code']
		);
		// 60 in a currency worth 2 per unit of the default one = 30 in the cart's currency.
		$this->assertSame(
			V::MINIMUM,
			V::check(
				$this->rule(
					array(
						'minimum_amount'          => 60.0,
						'minimum_amount_currency' => 2,
					)
				),
				$this->cart()
			)['code']
		);
		$this->assertSame(
			V::OK,
			V::check(
				$this->rule(
					array(
						'minimum_amount'          => 50.0,
						'minimum_amount_currency' => 2,
					)
				),
				$this->cart()
			)['code']
		);
		// Not checked while the carrier is not chosen.
		$this->assertSame( V::OK, V::check( $this->rule( array( 'minimum_amount' => 100.0 ) ), $this->cart(), false, false )['code'] );
	}

	public function test_product_groups_need_their_quantity_of_matching_products(): void {
		$by_category = $this->rule(
			array(
				'product_restriction' => 1,
				'product_groups'      => array(
					array(
						'quantity' => 2,
						'rules'    => array(
							array(
								'type'   => 'categories',
								'values' => array( 4 ),
							),
						),
					),
				),
			)
		);
		$this->assertSame( V::OK, V::check( $by_category, $this->cart() )['code'] );
		$by_category['product_groups'][0]['quantity'] = 3;
		$this->assertSame( V::PRODUCTS, V::check( $by_category, $this->cart() )['code'] );
		$this->assertSame( V::EMPTY_CART, V::check( $by_category, $this->cart( array( 'lines' => array() ) ) )['code'] );
	}

	public function test_selected_products_of_each_rule_type(): void {
		$lines = $this->cart()['lines'];
		$group = static fn( string $type, array $values, int $quantity = 1 ): array => array(
			'product_restriction' => 1,
			'product_groups'      => array(
				array(
					'quantity' => $quantity,
					'rules'    => array(
						array(
							'type'   => $type,
							'values' => $values,
						),
					),
				),
			),
		);
		$this->assertSame( array( '2-11' ), V::selected_products( $group( 'products', array( 2 ) ), $lines ) );
		$this->assertSame( array( '1-0' ), V::selected_products( $group( 'categories', array( 4 ) ), $lines ) );
		$this->assertSame( array( '2-11' ), V::selected_products( $group( 'attributes', array( 21 ) ), $lines ) );
		$this->assertSame( array( '1-0' ), V::selected_products( $group( 'manufacturers', array( 6 ) ), $lines ) );
		$this->assertSame( array( '1-0' ), V::selected_products( $group( 'suppliers', array( 9 ) ), $lines ) );
		$this->assertNull( V::selected_products( $group( 'products', array( 99 ) ), $lines ) );
		$this->assertSame( array(), V::selected_products( $this->rule(), $lines ) );
		// Every rule of a group must match: category 4 and product 2 have nothing in common.
		$both                                 = $group( 'categories', array( 4, 5 ) );
		$both['product_groups'][0]['rules'][] = array(
			'type'   => 'products',
			'values' => array( 2 ),
		);
		$this->assertSame( array( '2-11' ), V::selected_products( $both, $lines ) );
	}

	public function test_gift_line_does_not_count_once_the_rule_is_in_the_cart(): void {
		$rule  = array(
			'gift_product'           => 2,
			'gift_product_attribute' => 11,
			'product_restriction'    => 1,
			'product_groups'         => array(
				array(
					'quantity' => 1,
					'rules'    => array(
						array(
							'type'   => 'products',
							'values' => array( 2 ),
						),
					),
				),
			),
		);
		$lines = $this->cart()['lines'];
		$this->assertSame( array( '2-11' ), V::selected_products( $rule, $lines ) );
		$this->assertNull( V::selected_products( $rule, $lines, true ) );
	}

	public function test_rules_already_in_the_cart(): void {
		$other = array(
			'id_cart_rule'          => 9,
			'name'                  => 'Welcome',
			'priority'              => 1,
			'cart_rule_restriction' => 1,
			'gift_product'          => 0,
		);
		$this->assertSame( V::IN_CART, V::check( $this->rule(), $this->cart( array( 'in_cart' => array( array( 'id_cart_rule' => 7 ) + $other ) ) ) )['code'] );
		$this->assertSame( V::OK, V::check( $this->rule(), $this->cart( array( 'in_cart' => array( array( 'id_cart_rule' => 7 ) + $other ) ) ), true )['code'] );

		// Both limit their combinations and are not paired: the one with the better (lower) priority number stays.
		$limited = $this->rule( array( 'cart_rule_restriction' => 1 ) );
		$result  = V::check( $limited, $this->cart( array( 'in_cart' => array( $other ) ) ) );
		$this->assertSame( V::NOT_COMBINABLE, $result['code'] );
		$this->assertSame( 'Welcome', $result['name'] );
		$this->assertSame( V::OK, V::check( array( 'combinable' => array( 9 ) ) + $limited, $this->cart( array( 'in_cart' => array( $other ) ) ) )['code'] );
		$this->assertSame( V::OK, V::check( $this->rule(), $this->cart( array( 'in_cart' => array( $other ) ) ) )['code'] );
		$weaker = V::check( $limited, $this->cart( array( 'in_cart' => array( array( 'priority' => 5 ) + $other ) ) ) );
		$this->assertSame( V::OK, $weaker['code'] );
		$this->assertSame( array( 9 ), $weaker['remove'] );
	}

	public function test_a_cart_holding_only_gifts_is_empty(): void {
		$gift = array(
			'id_cart_rule'          => 9,
			'name'                  => 'Gift',
			'priority'              => 1,
			'cart_rule_restriction' => 0,
			'gift_product'          => 2,
		);
		$cart = $this->cart( array( 'lines' => array( $this->line( 2, 11, 1, array(), array(), 0, 0 ) ) ) );
		$this->assertSame( V::OK, V::check( $this->rule(), $cart )['code'] );
		$this->assertSame( V::EMPTY_CART, V::check( $this->rule(), array( 'in_cart' => array( $gift ) ) + $cart )['code'] );
	}

	public function test_every_code_has_both_messages(): void {
		foreach ( V::CODES as $code ) {
			$this->assertNotSame( '', V::message( $code, 'Welcome', true ), $code );
			$this->assertNotSame( '', V::message( $code, 'Welcome', false ), $code );
		}
		$this->assertStringContainsString( 'Welcome', V::message( V::NOT_COMBINABLE, 'Welcome', true ) );
	}
}
