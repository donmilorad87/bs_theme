<?php
/**
 * Tests for the WooCommerce import: the pure mapping of products, variations, stock, prices, order statuses,
 * coupons, shipping methods, tax rates and settings, and the HPOS / legacy order readers.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Migration\Plan;
use BlazingSun\Store\Service\Migration\Woo\WooMap;
use BlazingSun\Store\Service\Migration\Woo\WooOrderData;
use BlazingSun\Store\Service\Migration\Woo\WooPlan;
use PHPUnit\Framework\TestCase;

final class WooImportTest extends TestCase {

	public function test_steps_are_our_tables_in_the_thirty_bees_order(): void {
		$last = -1;
		foreach ( array_keys( WooPlan::steps() ) as $table ) {
			$index = Plan::index( $table );
			$this->assertGreaterThan( $last, $index, $table . ' must be a step of the thirty bees plan, in its order (deferred links and Undo rely on it).' );
			$last = $index;
		}
		$this->assertSame( 'configuration', array_key_last( WooPlan::steps() ) );
	}

	public function test_product_types(): void {
		$this->assertSame(
			array(
				'orderable' => true,
				'virtual'   => false,
				'note'      => '',
			),
			WooMap::product_kind( 'simple', false, false )
		);
		$this->assertTrue( WooMap::product_kind( 'simple', false, true )['virtual'], 'Downloadable means virtual.' );
		$this->assertTrue( WooMap::product_kind( 'variable', false, false )['orderable'] );
		$grouped = WooMap::product_kind( 'grouped', false, false );
		$this->assertFalse( $grouped['orderable'] );
		$this->assertNotSame( '', $grouped['note'] );
		$external = WooMap::product_kind( 'external', false, false );
		$this->assertFalse( $external['orderable'] );
		$this->assertNotSame( '', $external['note'] );
		$this->assertNull( WooMap::product_kind( 'subscription', false, false ), 'Types of other plugins are left out.' );
	}

	public function test_stock(): void {
		$this->assertSame(
			array(
				'quantity'     => 42,
				'out_of_stock' => 1,
			),
			WooMap::stock( 'yes', '42', 'notify', 'instock' )
		);
		$this->assertSame(
			array(
				'quantity'     => 0,
				'out_of_stock' => 0,
			),
			WooMap::stock( 'yes', '0', 'no', 'outofstock' )
		);
		$this->assertSame(
			array(
				'quantity'     => -2,
				'out_of_stock' => 1,
			),
			WooMap::stock( 'yes', '-2', 'yes', 'onbackorder' )
		);
		$this->assertSame(
			array(
				'quantity'     => 0,
				'out_of_stock' => 1,
			),
			WooMap::stock( 'no', '', 'no', 'instock' ),
			'Stock not counted but in stock: may always be ordered.'
		);
		$this->assertSame(
			array(
				'quantity'     => 0,
				'out_of_stock' => 0,
			),
			WooMap::stock( 'no', '', 'no', 'outofstock' )
		);
	}

	public function test_visibility_and_status(): void {
		$this->assertSame( 'both', WooMap::visibility( array() ) );
		$this->assertSame( 'search', WooMap::visibility( array( 'exclude-from-catalog' ) ) );
		$this->assertSame( 'catalog', WooMap::visibility( array( 'exclude-from-search', 'featured' ) ) );
		$this->assertSame( 'none', WooMap::visibility( array( 'exclude-from-catalog', 'exclude-from-search' ) ) );
		$this->assertSame( 1, WooMap::active( 'publish' ) );
		$this->assertSame( 0, WooMap::active( 'draft' ) );
		$this->assertSame( 0, WooMap::active( 'private' ) );
	}

	public function test_net_price_and_base_rate(): void {
		$rates = array(
			array(
				'country'  => 'DE',
				'state'    => '',
				'rate'     => '19.0000',
				'priority' => '1',
				'compound' => '0',
				'class'    => '',
				'order'    => '0',
			),
			array(
				'country'  => 'DE',
				'state'    => '',
				'rate'     => '7.0000',
				'priority' => '1',
				'compound' => '0',
				'class'    => 'reduced-rate',
				'order'    => '1',
			),
			array(
				'country'  => 'AT',
				'state'    => '',
				'rate'     => '20.0000',
				'priority' => '1',
				'compound' => '0',
				'class'    => '',
				'order'    => '2',
			),
			array(
				'country'  => 'CA',
				'state'    => '',
				'rate'     => '5.0000',
				'priority' => '1',
				'compound' => '0',
				'class'    => '',
				'order'    => '3',
			),
			array(
				'country'  => 'CA',
				'state'    => 'QC',
				'rate'     => '9.9750',
				'priority' => '2',
				'compound' => '1',
				'class'    => '',
				'order'    => '4',
			),
		);
		$this->assertEqualsWithDelta( 19.0, WooMap::base_rate( $rates, 'DE', 'BE', '' ), 0.0001 );
		$this->assertEqualsWithDelta( 7.0, WooMap::base_rate( $rates, 'DE', '', 'reduced-rate' ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, WooMap::base_rate( $rates, 'DE', '', 'zero-rate' ), 0.0001 );
		$this->assertEqualsWithDelta( 15.47375, WooMap::base_rate( $rates, 'CA', 'QC', '' ), 0.0001, 'A compound rate is charged on top.' );
		$this->assertEqualsWithDelta( 16.806723, WooMap::net( '20', 19.0, true ), 0.000001 );
		$this->assertEqualsWithDelta( 20.0, WooMap::net( '20', 19.0, false ), 0.000001 );
		$this->assertEqualsWithDelta( 0.0, WooMap::net( '', 19.0, true ), 0.000001 );
	}

	public function test_units_and_gtin(): void {
		$this->assertEqualsWithDelta( 0.5, WooMap::convert( '500', 'g', 'kg' ), 0.0001 );
		$this->assertEqualsWithDelta( 2.20462, WooMap::convert( '1', 'kg', 'lbs' ), 0.0001 );
		$this->assertEqualsWithDelta( 25.4, WooMap::convert( '1', 'in', 'mm' ), 0.0001 );
		$this->assertEqualsWithDelta( 3.0, WooMap::convert( '3', 'cm', 'cm' ), 0.0001 );
		$this->assertEqualsWithDelta( 3.0, WooMap::convert( '3', 'cm', 'furlong' ), 0.0001, 'An unknown unit is left as it is.' );
		$this->assertSame(
			array(
				'ean13'   => '4006381333931',
				'upc'     => '',
				'problem' => '',
			),
			WooMap::gtin( '4006381333931' )
		);
		$this->assertSame( '012345678905', WooMap::gtin( '012345678905' )['upc'] );
		$this->assertSame( '96385074', WooMap::gtin( '96385074' )['ean13'] );
		$this->assertNotSame( '', WooMap::gtin( '10012345678902' )['problem'], 'GTIN-14 does not fit.' );
		$this->assertSame(
			array(
				'ean13'   => '',
				'upc'     => '',
				'problem' => '',
			),
			WooMap::gtin( '' )
		);
	}

	public function test_sale_price_becomes_a_specific_price(): void {
		$sale = WooMap::sale( '90', '72', '1764547200', '1769903999', true );
		$this->assertEqualsWithDelta( 18.0, $sale['reduction'], 0.0001 );
		$this->assertSame( 'amount', $sale['reduction_type'] );
		$this->assertSame( 1, $sale['reduction_tax'] );
		$this->assertSame( '2025-12-01 00:00:00', $sale['from'] );
		$this->assertSame( '2026-01-31 23:59:59', $sale['to'] );
		$always = WooMap::sale( '20', '18', '', '', false );
		$this->assertSame( 0, $always['reduction_tax'] );
		$this->assertSame( '0000-00-00 00:00:00', $always['from'] );
		$this->assertNull( WooMap::sale( '20', '', '', '', true ), 'No sale price.' );
		$this->assertNull( WooMap::sale( '20', '25', '', '', true ), 'A "sale" price above the price is no reduction.' );
	}

	public function test_variation_becomes_a_combination_impact(): void {
		$this->assertEqualsWithDelta( 5.0, WooMap::impact( 45.0, 40.0 ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, WooMap::impact( 40.0, 40.0 ), 0.0001 );
		$this->assertEqualsWithDelta( 0.05, WooMap::impact( 0.25, 0.2 ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, WooMap::impact( 0.0, 0.2 ), 0.0001, 'An empty variation weight follows the product.' );
	}

	public function test_order_status_becomes_our_state(): void {
		$this->assertSame( 'BS_OS_BANKWIRE', WooMap::state( 'pending', 'bacs' ) );
		$this->assertSame( 'BS_OS_COD_VALIDATION', WooMap::state( 'on-hold', 'cod' ) );
		$this->assertSame( 'BS_OS_PAYPAL', WooMap::state( 'pending', 'ppcp-gateway' ) );
		$this->assertSame( 'BS_OS_PAYMENT', WooMap::state( 'processing', 'stripe' ) );
		$this->assertSame( 'BS_OS_DELIVERED', WooMap::state( 'completed', 'bacs' ) );
		$this->assertSame( 'BS_OS_CANCELED', WooMap::state( 'cancelled', 'bacs' ) );
		$this->assertSame( 'BS_OS_REFUND', WooMap::state( 'refunded', 'bacs' ) );
		$this->assertSame( 'BS_OS_ERROR', WooMap::state( 'failed', 'stripe' ) );
		$this->assertNull( WooMap::state( 'checkout-draft', 'stripe' ), 'Unfinished checkouts are not orders.' );
		$this->assertSame( 'BS_OS_PAYMENT', WooMap::state( 'shipped-custom', 'stripe', true ), 'A status of another plugin: paid or not.' );
		$this->assertSame( 'BS_OS_BANKWIRE', WooMap::state( 'shipped-custom', 'bacs', false ) );
		$this->assertSame( 'bankwire', WooMap::module( 'bacs' ) );
		$this->assertSame( 'cashondelivery', WooMap::module( 'cod' ) );
		$this->assertSame( 'paypal', WooMap::module( 'ppcp-gateway' ) );
		$this->assertSame( 'stripe', WooMap::module( 'stripe_cc' ) );
		$this->assertSame( 'cheque', WooMap::module( 'cheque' ) );
	}

	public function test_percent_coupon_with_restrictions(): void {
		$rule = WooMap::cart_rule(
			array(
				'discount_type'        => 'percent',
				'coupon_amount'        => '10',
				'individual_use'       => 'yes',
				'usage_limit'          => '100',
				'usage_count'          => '3',
				'usage_limit_per_user' => '1',
				'minimum_amount'       => '20',
				'maximum_amount'       => '',
				'date_expires'         => '1782777600',
				'free_shipping'        => 'no',
				'exclude_sale_items'   => 'yes',
				'product_ids'          => '',
				'product_categories'   => 'a:0:{}',
				'customer_email'       => 'a:0:{}',
			),
			true
		);
		$this->assertSame( '10', $rule['row']['reduction_percent'] );
		$this->assertSame( 0, $rule['row']['reduction_product'] );
		$this->assertSame( 97, $rule['row']['quantity'], 'Uses left.' );
		$this->assertSame( 1, $rule['row']['quantity_per_user'] );
		$this->assertSame( 1, $rule['row']['cart_rule_restriction'], 'Individual use: not combinable.' );
		$this->assertSame( '20', $rule['row']['minimum_amount'] );
		$this->assertSame( 1, $rule['row']['minimum_amount_tax'] );
		$this->assertSame( '2026-06-30 00:00:00', $rule['row']['date_to'] );
		$this->assertSame( 1, $rule['row']['active'] );
		$this->assertCount( 1, $rule['problems'], 'Sale items cannot be excluded.' );

		$fixed = WooMap::cart_rule(
			array(
				'discount_type'              => 'fixed_product',
				'coupon_amount'              => '3',
				'product_ids'                => '11,12',
				'product_categories'         => 'a:1:{i:0;i:23;}',
				'exclude_product_ids'        => '19',
				'exclude_product_categories' => 'a:1:{i:0;i:27;}',
				'usage_limit'                => '0',
				'limit_usage_to_x_items'     => '2',
				'date_expires'               => '',
				'customer_email'             => 'a:1:{i:0;s:13:"a@example.com";}',
			),
			false
		);
		$this->assertSame( -2, $fixed['row']['reduction_product'], 'Applies to the selected products.' );
		$this->assertSame( '3', $fixed['row']['reduction_amount'] );
		$this->assertSame( 0, $fixed['row']['reduction_tax'] );
		$this->assertSame( 1, $fixed['row']['product_restriction'] );
		$this->assertSame(
			array(
				'products'   => array( 11, 12 ),
				'categories' => array( 23 ),
			),
			$fixed['rules']
		);
		$this->assertSame( WooMap::UNLIMITED, $fixed['row']['quantity'] );
		$this->assertSame( '2099-12-31 23:59:59', $fixed['row']['date_to'] );
		$this->assertSame( array( 'a@example.com' ), $fixed['emails'] );
		$this->assertGreaterThanOrEqual( 3, count( $fixed['problems'] ), 'Exclusions, item limit and per-unit amount are reported.' );
	}

	public function test_fixed_cart_coupon_with_free_shipping(): void {
		$rule = WooMap::cart_rule(
			array(
				'discount_type'  => 'fixed_cart',
				'coupon_amount'  => '5',
				'free_shipping'  => 'yes',
				'minimum_amount' => '30',
				'maximum_amount' => '500',
			),
			true
		);
		$this->assertSame( '5', $rule['row']['reduction_amount'] );
		$this->assertSame( 1, $rule['row']['reduction_tax'] );
		$this->assertSame( 1, $rule['row']['free_shipping'] );
		$this->assertSame( 0, $rule['row']['cart_rule_restriction'] );
		$this->assertSame( 0, $rule['row']['product_restriction'] );
		$this->assertCount( 1, $rule['problems'], 'Maximum spend has no place.' );
	}

	public function test_shipping_methods_become_carriers(): void {
		$flat = WooMap::carrier(
			'flat_rate',
			array(
				'title'      => 'DHL',
				'cost'       => '4.90',
				'tax_status' => 'taxable',
			)
		);
		$this->assertSame( 'DHL', $flat['row']['name'] );
		$this->assertSame( 0, $flat['row']['is_free'] );
		$this->assertSame( array( array( 0.0, WooMap::NO_LIMIT, 4.9 ) ), $flat['ranges'] );
		$this->assertTrue( $flat['taxed'] );
		$this->assertSame( array(), $flat['problems'] );

		$formula = WooMap::carrier(
			'flat_rate',
			array(
				'title'      => 'EU',
				'cost'       => '9,90 + [qty] * 1',
				'tax_status' => 'none',
			)
		);
		$this->assertSame( array( array( 0.0, WooMap::NO_LIMIT, 9.9 ) ), $formula['ranges'] );
		$this->assertFalse( $formula['taxed'] );
		$this->assertCount( 1, $formula['problems'] );

		$free = WooMap::carrier(
			'free_shipping',
			array(
				'title'      => 'Free',
				'requires'   => 'min_amount',
				'min_amount' => '50',
			)
		);
		$this->assertSame( 0, $free['row']['is_free'], 'Free from an amount: a price range that starts there.' );
		$this->assertSame( 1, $free['row']['range_behavior'] );
		$this->assertSame( array( array( 50.0, WooMap::NO_LIMIT, 0.0 ) ), $free['ranges'] );

		$always = WooMap::carrier(
			'free_shipping',
			array(
				'title'    => 'Free',
				'requires' => '',
			)
		);
		$this->assertSame( 1, $always['row']['is_free'] );
		$this->assertNull(
			WooMap::carrier(
				'free_shipping',
				array(
					'title'    => 'Coupon',
					'requires' => 'coupon',
				)
			)['row'],
			'Free with a coupon: the coupon carries the free shipping.'
		);

		$pickup = WooMap::carrier(
			'local_pickup',
			array(
				'title' => 'Pick up',
				'cost'  => '0',
			)
		);
		$this->assertSame( 1, $pickup['row']['is_free'] );
		$this->assertNull( WooMap::carrier( 'table_rate', array( 'title' => 'x' ) )['row'] );
	}

	public function test_tax_rate_postcodes_become_rule_ranges(): void {
		$this->assertSame( array( array( '', '' ) ), WooMap::postcodes( array() )['ranges'] );
		$this->assertSame( array( array( '10115', '10115' ), array( '20000', '20999' ) ), WooMap::postcodes( array( '10115', '20000...20999' ) )['ranges'] );
		$wild = WooMap::postcodes( array( '10*' ) );
		$this->assertSame( array(), $wild['ranges'] );
		$this->assertCount( 1, $wild['problems'] );
		$this->assertSame( 2, WooMap::behavior( '1' ) );
		$this->assertSame( 1, WooMap::behavior( '0' ) );
	}

	public function test_settings_are_copied_only_where_we_have_them(): void {
		$out = WooMap::settings(
			array(
				'woocommerce_weight_unit'           => 'lbs',
				'woocommerce_dimension_unit'        => 'in',
				'woocommerce_calc_taxes'            => 'yes',
				'woocommerce_manage_stock'          => 'no',
				'woocommerce_enable_guest_checkout' => 'yes',
				'woocommerce_store_address'         => 'Unter den Linden 1',
				'woocommerce_store_city'            => 'Berlin',
				'woocommerce_store_postcode'        => '10117',
				'woocommerce_tax_round_at_subtotal' => 'yes',
				'woocommerce_email_from_address'    => 'shop@example.com',
				'woocommerce_allowed_countries'     => 'all',
			),
			array( 'BS_WEIGHT_UNIT', 'BS_DIMENSION_UNIT', 'BS_TAX', 'BS_STOCK_MANAGEMENT', 'BS_GUEST_CHECKOUT_ENABLED', 'BS_SHOP_ADDR1', 'BS_SHOP_CITY', 'BS_ROUND_TYPE', 'BS_SHOP_EMAIL' )
		);
		$this->assertSame( 'lb', $out['values']['BS_WEIGHT_UNIT'] );
		$this->assertSame( 'in', $out['values']['BS_DIMENSION_UNIT'] );
		$this->assertSame( '1', $out['values']['BS_TAX'] );
		$this->assertSame( '0', $out['values']['BS_STOCK_MANAGEMENT'] );
		$this->assertSame( '1', $out['values']['BS_GUEST_CHECKOUT_ENABLED'] );
		$this->assertSame( 'Unter den Linden 1', $out['values']['BS_SHOP_ADDR1'] );
		$this->assertSame( '3', $out['values']['BS_ROUND_TYPE'] );
		$this->assertArrayNotHasKey( 'BS_SHOP_CODE', $out['values'], 'Not one of our settings.' );
		$this->assertArrayHasKey( 'woocommerce_store_postcode', $out['skipped'] );
		$this->assertArrayHasKey( 'woocommerce_allowed_countries', $out['skipped'] );
	}

	/**
	 * The same order as WooCommerce stores it in its order tables (HPOS) and in posts (legacy).
	 *
	 * @return array{0:array<string,mixed>,1:array<string,mixed>}
	 */
	private static function order_fixtures(): array {
		$hpos   = WooOrderData::from_hpos(
			array(
				'id'                   => '66',
				'status'               => 'wc-completed',
				'currency'             => 'EUR',
				'type'                 => 'shop_order',
				'tax_amount'           => '14.51000000',
				'total_amount'         => '90.90000000',
				'customer_id'          => '3',
				'billing_email'        => 'anna@example.com',
				'date_created_gmt'     => '2026-11-20 15:05:00',
				'date_updated_gmt'     => '2026-12-09 22:15:08',
				'parent_order_id'      => '0',
				'payment_method'       => 'stripe',
				'payment_method_title' => 'Card',
				'transaction_id'       => 'ch_1',
				'customer_note'        => 'Ring twice',
			),
			array(
				array(
					'address_type' => 'billing',
					'first_name'   => 'Anna',
					'last_name'    => 'Schmidt',
					'company'      => '',
					'address_1'    => 'Str. 12',
					'address_2'    => '',
					'city'         => 'Berlin',
					'state'        => 'BE',
					'postcode'     => '10115',
					'country'      => 'DE',
					'email'        => 'anna@example.com',
					'phone'        => '1',
				),
				array(
					'address_type' => 'shipping',
					'first_name'   => 'Anna',
					'last_name'    => 'Schmidt',
					'company'      => 'ACME',
					'address_1'    => 'Str. 12',
					'address_2'    => '',
					'city'         => 'Berlin',
					'state'        => 'BE',
					'postcode'     => '10115',
					'country'      => 'DE',
					'email'        => null,
					'phone'        => '1',
				),
			),
			array(
				'prices_include_tax'    => '1',
				'date_paid_gmt'         => '2026-11-20 15:06:00',
				'date_completed_gmt'    => '2026-11-21 08:00:00',
				'shipping_tax_amount'   => '0.00000000',
				'shipping_total_amount' => '4.12000000',
				'discount_tax_amount'   => '1.61000000',
				'discount_total_amount' => '8.49000000',
			),
			array( '_order_number' => 'A-66' )
		);
		$legacy = WooOrderData::from_legacy(
			array(
				'ID'                => '66',
				'post_type'         => 'shop_order',
				'post_status'       => 'wc-completed',
				'post_parent'       => '0',
				'post_date_gmt'     => '2026-11-20 15:05:00',
				'post_modified_gmt' => '2026-12-09 22:15:08',
				'post_excerpt'      => 'Ring twice',
			),
			array(
				'_order_currency'       => 'EUR',
				'_order_total'          => '90.90',
				'_order_tax'            => '14.51',
				'_order_shipping'       => '4.12',
				'_order_shipping_tax'   => '0',
				'_cart_discount'        => '8.49',
				'_cart_discount_tax'    => '1.61',
				'_customer_user'        => '3',
				'_billing_email'        => 'anna@example.com',
				'_billing_first_name'   => 'Anna',
				'_billing_last_name'    => 'Schmidt',
				'_billing_company'      => '',
				'_billing_address_1'    => 'Str. 12',
				'_billing_address_2'    => '',
				'_billing_city'         => 'Berlin',
				'_billing_state'        => 'BE',
				'_billing_postcode'     => '10115',
				'_billing_country'      => 'DE',
				'_billing_phone'        => '1',
				'_shipping_first_name'  => 'Anna',
				'_shipping_last_name'   => 'Schmidt',
				'_shipping_company'     => 'ACME',
				'_shipping_address_1'   => 'Str. 12',
				'_shipping_address_2'   => '',
				'_shipping_city'        => 'Berlin',
				'_shipping_state'       => 'BE',
				'_shipping_postcode'    => '10115',
				'_shipping_country'     => 'DE',
				'_shipping_phone'       => '1',
				'_payment_method'       => 'stripe',
				'_payment_method_title' => 'Card',
				'_transaction_id'       => 'ch_1',
				'_date_paid'            => '1795187160',
				'_date_completed'       => '1795248000',
				'_prices_include_tax'   => 'yes',
				'_order_number'         => 'A-66',
			)
		);

		return array( $hpos, $legacy );
	}

	public function test_hpos_and_legacy_orders_read_the_same(): void {
		[ $hpos, $legacy ] = self::order_fixtures();
		$this->assertSame( $hpos, $legacy );
		$this->assertSame( 'completed', $hpos['status'] );
		$this->assertSame( 3, $hpos['customer_id'] );
		$this->assertSame( 'A-66', $hpos['number'] );
		$this->assertTrue( $hpos['incl'] );
		$this->assertSame( '2026-11-20 15:06:00', $hpos['paid'] );
		$this->assertSame( 'ACME', $hpos['shipping']['company'] );
		$this->assertSame( 'Ring twice', $hpos['note'] );
	}

	public function test_refunds_read_the_same(): void {
		$hpos   = WooOrderData::from_hpos(
			array(
				'id'                   => '70',
				'status'               => 'wc-completed',
				'type'                 => 'shop_order_refund',
				'currency'             => 'EUR',
				'tax_amount'           => '-2.59',
				'total_amount'         => '-16.20',
				'customer_id'          => null,
				'billing_email'        => null,
				'date_created_gmt'     => '2026-12-09 22:15:09',
				'date_updated_gmt'     => '2026-12-09 22:15:09',
				'parent_order_id'      => '66',
				'payment_method'       => null,
				'payment_method_title' => null,
				'transaction_id'       => null,
				'customer_note'        => null,
			),
			array(),
			array(),
			array(
				'_refund_amount' => '16.20',
				'_refund_reason' => 'Wrong size',
			)
		);
		$legacy = WooOrderData::from_legacy(
			array(
				'ID'                => '70',
				'post_type'         => 'shop_order_refund',
				'post_status'       => 'wc-completed',
				'post_parent'       => '66',
				'post_date_gmt'     => '2026-12-09 22:15:09',
				'post_modified_gmt' => '2026-12-09 22:15:09',
				'post_excerpt'      => 'Wrong size',
			),
			array(
				'_order_currency' => 'EUR',
				'_order_total'    => '-16.20',
				'_order_tax'      => '-2.59',
				'_refund_amount'  => '16.20',
				'_refund_reason'  => 'Wrong size',
			)
		);
		$this->assertSame( $hpos, $legacy );
		$this->assertSame( 66, $hpos['parent'] );
		$this->assertSame( 16.2, $hpos['refund_amount'] );
		$this->assertSame( 'Wrong size', $hpos['refund_reason'] );
	}

	public function test_order_totals(): void {
		[ $order ] = self::order_fixtures();
		$lines     = array(
			array(
				'subtotal'     => 37.815126,
				'subtotal_tax' => 7.18,
			),
			array(
				'subtotal'     => 30.252101,
				'subtotal_tax' => 5.75,
			),
		);
		$fees      = array(
			array(
				'total' => 2.0,
				'tax'   => 0.0,
			),
		);
		$totals    = WooMap::totals( $order, $lines, $fees, true );
		$this->assertEqualsWithDelta( 68.067227, $totals['total_products'], 0.000001 );
		$this->assertEqualsWithDelta( 80.997227, $totals['total_products_wt'], 0.000001 );
		$this->assertEqualsWithDelta( 10.1, $totals['total_discounts_tax_incl'], 0.000001 );
		$this->assertEqualsWithDelta( 8.49, $totals['total_discounts_tax_excl'], 0.000001 );
		$this->assertEqualsWithDelta( 4.12, $totals['total_shipping_tax_incl'], 0.000001 );
		$this->assertEqualsWithDelta( 90.9, $totals['total_paid_tax_incl'], 0.000001 );
		$this->assertEqualsWithDelta( 76.39, $totals['total_paid_tax_excl'], 0.000001 );
		$this->assertEqualsWithDelta( 90.9, $totals['total_paid_real'], 0.000001 );
		$this->assertEqualsWithDelta( 2.0, $totals['payment_fee'], 0.000001 );
		$this->assertSame( 0.0, WooMap::totals( $order, $lines, array(), false )['total_paid_real'], 'Not paid: nothing received.' );
	}
}
