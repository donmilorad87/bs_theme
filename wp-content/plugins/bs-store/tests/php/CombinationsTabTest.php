<?php
/**
 * Combinations tab: reading the posted combination fields.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\Pages\ProductTabs\CombinationsTab;
use PHPUnit\Framework\TestCase;

final class CombinationsTabTest extends TestCase {

	public function testAGoodFormGivesTheColumns(): void {
		$read = CombinationsTab::read(
			array(
				'reference'         => ' TS-M ',
				'ean13'             => '4006381333931',
				'upc'               => '',
				'wholesale_price'   => '3,5',
				'price_type'        => 'reduction',
				'price'             => '2',
				'weight'            => '-0.25',
				'unit_price_impact' => '1',
				'ecotax'            => '',
				'minimal_quantity'  => '2',
				'available_date'    => '2027-01-31',
				'quantity'          => '12',
			)
		);

		$this->assertSame( array(), $read['errors'] );
		$this->assertSame( 'TS-M', $read['row']['reference'] );
		$this->assertSame( 3.5, $read['row']['wholesale_price'] );
		$this->assertSame( -2.0, $read['row']['price'] );
		$this->assertSame( -0.25, $read['row']['weight'], 'weight can go down' );
		$this->assertSame( 0.0, $read['row']['ecotax'] );
		$this->assertSame( 2, $read['row']['minimal_quantity'] );
		$this->assertSame( '2027-01-31', $read['row']['available_date'] );
		$this->assertSame( 12, $read['quantity'] );
	}

	public function testBadValuesAreRefusedField(): void {
		$read = CombinationsTab::read(
			array(
				'ean13'            => '12AB',
				'upc'              => '1234567890123',
				'wholesale_price'  => '-1',
				'price_type'       => 'increase',
				'price'            => 'x',
				'weight'           => 'heavy',
				'minimal_quantity' => '0',
				'available_date'   => '31.01.2027',
				'quantity'         => '1.5',
			)
		);

		$this->assertSame(
			array( 'ean13', 'upc', 'wholesale_price', 'price', 'weight', 'minimal_quantity', 'available_date', 'quantity' ),
			array_keys( $read['errors'] )
		);
	}

	public function testAnEmptyQuantityLeavesTheStockAlone(): void {
		$this->assertNull( CombinationsTab::read( array( 'quantity' => '' ) )['quantity'] );
		$this->assertSame( 1, CombinationsTab::read( array() )['row']['minimal_quantity'] );
	}
}
