<?php
/**
 * Tests for the Prices tab's input rules: a new specific price and the priority order.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\Pages\ProductTabs\PricesTab;
use PHPUnit\Framework\TestCase;

final class PricesTabTest extends TestCase {

	public function testPercentageDiscountIsStoredAsAFractionWithTheBasePriceKept(): void {
		$new = PricesTab::new_specific_price(
			array(
				'id_group'         => '3',
				'leave_base_price' => '1',
				'reduction'        => '15',
				'reduction_type'   => 'percentage',
				'from'             => '2026-12-01T08:00',
			),
			10
		);
		$this->assertSame( array(), $new['errors'] );
		$this->assertSame( 0.15, $new['row']['reduction'] );
		$this->assertSame( -1.0, $new['row']['price'] );
		$this->assertSame( 3, $new['row']['id_group'] );
		$this->assertSame( 1, $new['row']['from_quantity'] );
		$this->assertSame( '2026-12-01 08:00', $new['row']['from'] );
		$this->assertSame( 10, $new['row']['id_product'] );
	}

	public function testFixedPriceWithAmountDiscount(): void {
		$new = PricesTab::new_specific_price(
			array(
				'price'          => '49,90',
				'reduction'      => '5',
				'reduction_type' => 'amount',
				'reduction_tax'  => '0',
				'from_quantity'  => '3',
			),
			10
		);
		$this->assertSame( 49.9, $new['row']['price'] );
		$this->assertSame( 5.0, $new['row']['reduction'] );
		$this->assertSame( 0, $new['row']['reduction_tax'] );
		$this->assertSame( 3, $new['row']['from_quantity'] );
	}

	public function testRefusedInput(): void {
		$nothing = PricesTab::new_specific_price( array( 'leave_base_price' => '1' ), 10 );
		$this->assertNull( $nothing['row'] );
		$this->assertArrayHasKey( 'sp_reduction', $nothing['errors'] );

		$this->assertArrayHasKey(
			'sp_reduction',
			PricesTab::new_specific_price(
				array(
					'price'     => '1',
					'reduction' => '150',
				),
				10
			)['errors']
		);
		$this->assertArrayHasKey( 'sp_price', PricesTab::new_specific_price( array( 'price' => '-3' ), 10 )['errors'] );
		$this->assertArrayHasKey(
			'sp_from',
			PricesTab::new_specific_price(
				array(
					'price' => '1',
					'from'  => 'tomorrow',
				),
				10
			)['errors']
		);
		$this->assertArrayHasKey(
			'sp_to',
			PricesTab::new_specific_price(
				array(
					'price' => '1',
					'from'  => '2026-12-02 00:00',
					'to'    => '2026-12-01 00:00',
				),
				10
			)['errors']
		);
	}

	public function testPriorityOrderKeepsFirstChoicesAndAddsTheMissingFields(): void {
		$this->assertSame( 'id_group;id_shop;id_currency;id_country', PricesTab::posted_priority( array( 'sp_priority' => array( 'id_group', 'id_shop', 'id_shop', 'nonsense' ) ) ) );
		$this->assertSame( 'id_shop;id_currency;id_country;id_group', PricesTab::posted_priority( array() ) );
	}
}
