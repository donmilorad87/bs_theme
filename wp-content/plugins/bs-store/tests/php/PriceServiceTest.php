<?php
/**
 * Tests for PriceService: it feeds the calculator the right rows and keeps them for the request.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\PriceContext;
use BlazingSun\Store\Service\PriceService;
use PHPUnit\Framework\TestCase;
use wpdb;

final class PriceServiceTest extends TestCase {

	private function context(): PriceContext {
		return new PriceContext( id_currency: 1, default_currency: 1, id_country: 190, id_group: 3, now: '2026-12-08 12:00:00' );
	}

	public function testPriceUsesTaxCategoryDiscountCombinationAndSpecificPrice(): void {
		$db          = new wpdb();
		$db->results = array(
			array(
				'id_product'         => 10,
				'price'              => '100.000000',
				'ecotax'             => '0',
				'id_tax_rules_group' => 2,
				'unit_price_ratio'   => '0',
			),
			array(
				array(
					'id_country'   => 190,
					'id_state'     => 0,
					'zipcode_from' => '',
					'zipcode_to'   => '',
					'behavior'     => 0,
					'rate'         => '20.000',
				),
			),
			null,
			'10.00',
			array(
				'id_product_attribute' => 4,
				'price'                => '10.000000',
				'ecotax'               => '0',
				'unit_price_impact'    => '0',
			),
			array(
				array(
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
					'price'                  => '-1',
					'from_quantity'          => 1,
					'reduction'              => '0.100000',
					'reduction_tax'          => 1,
					'reduction_type'         => 'percentage',
					'from'                   => null,
					'to'                     => null,
				),
			),
		);
		$service     = new PriceService( $db, new Configuration( $db ) );
		$result      = $service->price( 10, 4, 1, $this->context() );
		// 100 + 10 = 110; −10 % = 99; −10 % category = 89.1; × 1.2: 132 → 118.8 → 106.92.
		$this->assertSame( 89.1, $result->price_excl );
		$this->assertSame( 106.92, $result->price_incl );

		$calls = count( $db->calls );
		$service->price( 10, 4, 1, $this->context() );
		$this->assertCount( $calls, $db->calls, 'second call is served from the request cache' );
		$this->assertSame( 20.0, $service->product_tax_rate( 10, $this->context() ) );
	}

	public function testMissingProductCostsNothing(): void {
		$db          = new wpdb();
		$db->results = array( null );
		$this->assertSame( 0.0, ( new PriceService( $db, new Configuration( $db ) ) )->price( 99, 0, 1, $this->context() )->price() );
	}
}
