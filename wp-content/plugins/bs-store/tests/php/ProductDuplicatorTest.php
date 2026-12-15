<?php
/**
 * Duplicating a product: the copy is switched off, gets a free friendly URL and reference, and takes its rows along.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\ProductDuplicator;
use PHPUnit\Framework\TestCase;
use wpdb;

final class ProductDuplicatorTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
	}

	/**
	 * Inserts into one table.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function inserts( string $table ): array {
		$rows = array();
		foreach ( $this->db->calls as $call ) {
			if ( 'insert' === $call[0] && 'wp_bs_store_' . $table === $call[1][0] ) {
				$rows[] = $call[1][1];
			}
		}

		return $rows;
	}

	public function testTheFriendlyUrlGetsTheFirstFreeNumber(): void {
		$this->assertSame( 'shoe', ProductDuplicator::free_rewrite( 'shoe', array( 'shoes' ) ) );
		$this->assertSame( 'shoe_1', ProductDuplicator::free_rewrite( 'shoe', array( 'shoe' ) ) );
		$this->assertSame( 'shoe_2', ProductDuplicator::free_rewrite( 'shoe_1', array( 'shoe', 'shoe_1' ) ) );
	}

	public function testTheReferenceGetsTheNextNumberOfItsFamily(): void {
		$this->assertSame( '', ProductDuplicator::next_reference( '', array() ) );
		$this->assertSame( 'AB_1', ProductDuplicator::next_reference( 'AB', array() ) );
		$this->assertSame( 'AB_4', ProductDuplicator::next_reference( 'AB_1', array( 'AB_1', 'AB_3', 'AB_x' ) ) );
	}

	public function testAMissingProductIsNotCopied(): void {
		$this->db->results = array( null );

		$this->assertSame( 0, ( new ProductDuplicator( $this->db ) )->duplicate( 5 )['id'] );
		$this->assertSame( array(), $this->inserts( 'product' ) );
	}

	public function testTheCopyIsSwitchedOffAndTakesItsRowsAlong(): void {
		$this->db->results = array(
			// The product.
			array(
				'id_product'              => 5,
				'name'                    => 'Shoe',
				'link_rewrite'            => 'shoe',
				'reference'               => 'SH',
				'active'                  => 1,
				'indexed'                 => 1,
				'cache_default_attribute' => 40,
			),
			// Friendly URLs and references in use.
			array( array( 'link_rewrite' => 'shoe' ) ),
			array( array( 'reference' => 'SH_1' ) ),
			// Images, combinations, then per combination its attribute values and images.
			array(
				array(
					'id_image'      => 30,
					'id_product'    => 5,
					'id_attachment' => 99,
					'cover'         => 1,
				),
			),
			array(
				array(
					'id_product_attribute' => 40,
					'id_product'           => 5,
					'reference'            => 'SH-RED',
				),
			),
			array(
				array(
					'id_attribute'         => 3,
					'id_product_attribute' => 40,
				),
			),
			array(
				array(
					'id_product_attribute' => 40,
					'id_image'             => 30,
				),
			),
			// Features: one picked from the list, one typed on the product.
			array(
				array(
					'id_feature'       => 1,
					'id_feature_value' => 11,
					'value'            => 'Cotton',
					'custom'           => 0,
				),
				array(
					'id_feature'       => 2,
					'id_feature_value' => 12,
					'value'            => '42 cm',
					'custom'           => 1,
				),
			),
			// category_product.
			array(
				array(
					'id_category' => 2,
					'id_product'  => 5,
					'position'    => 3,
				),
			),
		);

		$result = ( new ProductDuplicator( $this->db ) )->duplicate( 5 );

		$this->assertSame(
			array(
				'id'       => 7,
				'complete' => true,
			),
			$result
		);
		$product = $this->inserts( 'product' )[0];
		$this->assertArrayNotHasKey( 'id_product', $product );
		$this->assertSame( 'Shoe', $product['name'], 'the name is kept' );
		$this->assertSame( 0, $product['active'] );
		$this->assertSame( 0, $product['indexed'] );
		$this->assertSame( 'shoe_1', $product['link_rewrite'] );
		$this->assertSame( 'SH_2', $product['reference'] );

		$this->assertSame( 99, $this->inserts( 'image' )[0]['id_attachment'], 'the copy shows the same media file' );
		$this->assertArrayNotHasKey( 'id_image', $this->inserts( 'image' )[0] );
		$this->assertSame( 'SH-RED', $this->inserts( 'product_attribute' )[0]['reference'] );
		$this->assertSame(
			array(
				'id_attribute'         => 3,
				'id_product_attribute' => 7,
			),
			$this->inserts( 'product_attribute_combination' )[0]
		);
		$this->assertSame(
			array(
				'id_product_attribute' => 7,
				'id_image'             => 7,
			),
			$this->inserts( 'product_attribute_image' )[0]
		);
		$this->assertContains(
			array( 'update', array( 'wp_bs_store_product', array( 'cache_default_attribute' => 7 ), array( 'id_product' => 7 ) ) ),
			$this->db->calls,
			'the copy\'s default combination is its own copy, not the original\'s'
		);
		$this->assertSame(
			array(
				'id_feature' => 2,
				'value'      => '42 cm',
				'custom'     => 1,
			),
			$this->inserts( 'feature_value' )[0],
			'a typed value is copied, not shared'
		);
		$this->assertCount( 2, $this->inserts( 'feature_product' ) );
		$this->assertSame( 11, $this->inserts( 'feature_product' )[0]['id_feature_value'] );
		$this->assertSame(
			array(
				'id_category' => 2,
				'id_product'  => 7,
				'position'    => 3,
			),
			$this->inserts( 'category_product' )[0]
		);
	}
}
