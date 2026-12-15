<?php
/**
 * Product editor rules with logic: image order and cover, tags, pack items, deleting a product, the read service.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\Pages\ProductTabs\ImagesTab;
use BlazingSun\Store\Admin\Pages\ProductTabs\InformationTab;
use BlazingSun\Store\Admin\Pages\ProductTabs\PackTab;
use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\ProductRepository;
use PHPUnit\Framework\TestCase;
use wpdb;

final class ProductEditorTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	public function testImagesAreSortedRenumberedAndHaveExactlyOneCover(): void {
		$rows = ImagesTab::normalise(
			array(
				'i4' => array(
					'id_image'      => 4,
					'id_attachment' => 40,
					'position'      => 3,
					'legend'        => 'Back',
				),
				'n1' => array(
					'id_attachment' => 41,
					'position'      => 1,
				),
				'n2' => array(
					'id_attachment' => 0,
					'position'      => 2,
				),
				'n3' => 'not a row',
			),
			'i4'
		);

		$this->assertSame( array( 41, 40 ), array_column( $rows, 'id_attachment' ), 'rows without a file are dropped, the rest sorted' );
		$this->assertSame( array( 1, 2 ), array_column( $rows, 'position' ) );
		$this->assertSame( array( 0, 1 ), array_column( $rows, 'cover' ) );
		$this->assertSame( 4, $rows[1]['id_image'] );
	}

	public function testWithoutAValidCoverTheFirstImageIsTheCover(): void {
		$rows = ImagesTab::normalise(
			array(
				'a' => array(
					'id_attachment' => 1,
					'position'      => 2,
				),
				'b' => array(
					'id_attachment' => 2,
					'position'      => 2,
				),
			),
			'gone'
		);

		$this->assertSame( array( 1, 2 ), array_column( $rows, 'id_attachment' ), 'equal numbers keep their order' );
		$this->assertSame( array( 1, 0 ), array_column( $rows, 'cover' ) );
		$this->assertSame( array(), ImagesTab::normalise( array(), 'a' ) );
	}

	public function testTagsAreSplitTrimmedAndDeduplicated(): void {
		$this->assertSame(
			array( 'Summer', 'red dress' ),
			InformationTab::tag_names( ' Summer, red dress ,summer,, <b>, ' . str_repeat( 'x', 33 ) . ', a=b' )
		);
	}

	public function testTheProductTypeComesFromItsFlags(): void {
		$this->assertSame( InformationTab::TYPE_STANDARD, InformationTab::type( new Product() ) );
		$this->assertSame( InformationTab::TYPE_PACK, InformationTab::type( new Product( array( 'cache_is_pack' => 1 ) ) ) );
		$this->assertSame( InformationTab::TYPE_VIRTUAL, InformationTab::type( new Product( array( 'is_virtual' => 1 ) ) ) );
		$this->assertSame( InformationTab::TYPE_STANDARD, InformationTab::posted_type( new Product( array( 'is_virtual' => 1 ) ), array( 'type_product' => '9' ) ) );
	}

	public function testPackItemsAddUpAndNeedAtLeastOne(): void {
		$this->assertSame(
			array(
				3 => 3,
				5 => 1,
			),
			PackTab::posted(
				array(
					'pack_items'    => array( '3', '5', '3', '0' ),
					'pack_quantity' => array( '2', '0', '1', '4' ),
				)
			)
		);
		$this->assertSame( array(), PackTab::posted( array( 'pack_items' => 'x' ) ) );
	}

	public function testDeletingAProductEmptiesEveryProductTable(): void {
		$this->assertTrue( ( new Product( array( 'id_product' => 9 ) ) )->delete() );

		$sql = implode( "\n", array_column( array_filter( $this->db->calls, static fn( array $call ): bool => 'query' === $call[0] ), 1 ) );
		foreach ( array_keys( Product::LINK_TABLES ) + array( 'x' => 'product_attribute_combination' ) as $table ) {
			$this->assertStringContainsString( 'wp_bs_store_' . $table, $sql, $table );
		}
		$this->assertStringContainsString( 'id_product_2 = %d', $sql, 'other products drop it from their accessories' );
		$this->assertStringContainsString( 'id_product_item = %d', $sql, 'packs drop it' );
		$this->assertSame( array( 'delete', array( 'wp_bs_store_product', array( 'id_product' => 9 ) ) ), end( $this->db->calls ) );
	}

	public function testTheRepositoryShapesItsRows(): void {
		$this->db->results = array(
			array(
				array(
					'id_image'      => '3',
					'id_attachment' => '30',
					'position'      => '1',
					'cover'         => '1',
					'legend'        => 'Front',
				),
			),
			array(
				array(
					'id_product_attribute' => '8',
					'reference'            => 'R',
				),
			),
			array(
				array(
					'id_product_attribute' => '8',
					'id_attribute'         => '2',
				),
				array(
					'id_product_attribute' => '8',
					'id_attribute'         => '5',
				),
			),
		);
		$repository        = new ProductRepository( $this->db );

		$this->assertSame(
			array(
				array(
					'id_image'      => 3,
					'id_attachment' => 30,
					'position'      => 1,
					'cover'         => 1,
					'legend'        => 'Front',
				),
			),
			$repository->images( 4 )
		);
		$this->assertSame( array( 2, 5 ), $repository->combinations( 4 )[0]['attributes'] );
		$this->assertSame( array(), $repository->labels( array( 0 ) ), 'no query for no ids' );
	}
}
