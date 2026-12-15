<?php
/**
 * Tests of BlockAttributes: block settings saved in post content are cleaned before a block uses them.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Blocks\BlockAttributes;
use PHPUnit\Framework\TestCase;

final class BlockAttributesTest extends TestCase {

	public function test_defaults_for_nothing(): void {
		$clean = BlockAttributes::clean( array() );

		$this->assertSame( 'current', $clean['source'] );
		$this->assertSame( 4, $clean['columns'] );
		$this->assertSame( 8, $clean['perPage'] );
		$this->assertSame( array(), $clean['products'] );
		$this->assertSame( '', $clean['order'] );
		$this->assertTrue( $clean['pagination'] );
		$this->assertSame( 'manufacturer', $clean['kind'] );
	}

	public function test_unknown_choices_fall_back(): void {
		$clean = BlockAttributes::clean(
			array(
				'source' => 'everything',
				'order'  => 'p.id; DROP TABLE',
				'kind'   => 'seller',
			)
		);

		$this->assertSame( 'current', $clean['source'] );
		$this->assertSame( '', $clean['order'] );
		$this->assertSame( 'manufacturer', $clean['kind'] );
	}

	public function test_numbers_are_kept_in_range(): void {
		$clean = BlockAttributes::clean(
			array(
				'columns'  => 40,
				'perPage'  => -3,
				'category' => '-7',
				'sample'   => '12abc',
			)
		);

		$this->assertSame( 6, $clean['columns'] );
		$this->assertSame( 1, $clean['perPage'] );
		$this->assertSame( 7, $clean['category'] );
		$this->assertSame( 12, $clean['sample'] );
	}

	public function test_product_list_is_ids_only_without_repeats_and_capped(): void {
		$clean = BlockAttributes::clean( array( 'products' => array_merge( array( '3', 3, 0, 'x', -5 ), range( 10, 80 ) ) ) );

		$this->assertSame( array( 3, 5 ), array_slice( $clean['products'], 0, 2 ) );
		$this->assertCount( BlockAttributes::MAX_PRODUCTS, $clean['products'] );
		$this->assertSame( array(), BlockAttributes::clean( array( 'products' => 'not a list' ) )['products'] );
	}

	public function test_text_and_switches(): void {
		$clean = BlockAttributes::clean(
			array(
				'heading'      => '<b>Our</b> picks ' . str_repeat( 'x', 300 ),
				'pagination'   => 0,
				'tabs'         => '1',
				'availability' => false,
				'order'        => 'price:asc',
				'source'       => 'sale',
			)
		);

		$this->assertStringStartsWith( 'Our picks', $clean['heading'] );
		$this->assertSame( 120, mb_strlen( $clean['heading'] ) );
		$this->assertFalse( $clean['pagination'] );
		$this->assertTrue( $clean['tabs'] );
		$this->assertFalse( $clean['availability'] );
		$this->assertSame( 'price:asc', $clean['order'] );
		$this->assertSame( 'sale', $clean['source'] );
	}
}
