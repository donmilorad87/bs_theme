<?php
/**
 * Tests of ProductPage::hide_sold_out(): BS_DISP_UNAVAILABLE_ATTR = 0 hides sold-out combinations.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\ProductPage;
use PHPUnit\Framework\TestCase;

final class ProductPageTest extends TestCase {

	private static function combination( int $id, array $attributes, string $state ): array {
		return array(
			'id'           => $id,
			'attributes'   => $attributes,
			'availability' => array(
				'state'     => $state,
				'orderable' => 'out_of_stock' !== $state,
			),
		);
	}

	private static function attribute_groups(): array {
		return array(
			array(
				'id'     => 1,
				'name'   => 'Size',
				'values' => array(
					array( 'id' => 10 ),
					array( 'id' => 11 ),
				),
			),
			array(
				'id'     => 2,
				'name'   => 'Colour',
				'values' => array(
					array( 'id' => 20 ),
					array( 'id' => 21 ),
				),
			),
		);
	}

	public function test_sold_out_combinations_and_their_lone_values_go(): void {
		$picker                  = array(
			'default'      => 5,
			'combinations' => array(
				self::combination( 5, array( 10, 20 ), 'out_of_stock' ),
				self::combination( 6, array( 11, 20 ), 'in_stock' ),
				self::combination( 7, array( 11, 21 ), 'out_of_stock' ),
			),
		);
		list( $groups, $picker ) = ProductPage::hide_sold_out( self::attribute_groups(), $picker );
		$this->assertSame( array( 6 ), array_column( $picker['combinations'], 'id' ) );
		$this->assertSame( 6, $picker['default'], 'a hidden default gives way to the first one left' );
		$this->assertSame( array( array( 11 ), array( 20 ) ), array_map( static fn( array $g ): array => array_column( $g['values'], 'id' ), $groups ) );
	}

	public function test_backorders_and_unavailable_stay(): void {
		$picker = array(
			'default'      => 5,
			'combinations' => array(
				self::combination( 5, array( 10, 20 ), 'backorder' ),
				self::combination( 6, array( 11, 21 ), 'last_items' ),
			),
		);
		$this->assertSame( array( self::attribute_groups(), $picker ), ProductPage::hide_sold_out( self::attribute_groups(), $picker ) );
	}

	public function test_nothing_is_hidden_when_everything_is_sold_out(): void {
		$picker = array(
			'default'      => 5,
			'combinations' => array( self::combination( 5, array( 10, 20 ), 'out_of_stock' ) ),
		);
		$this->assertSame( array( self::attribute_groups(), $picker ), ProductPage::hide_sold_out( self::attribute_groups(), $picker ) );
	}
}
