<?php
/**
 * Tests of Service\StoreSchema: the Schema.org nodes of store pages.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\StoreSchema;
use PHPUnit\Framework\TestCase;

final class StoreSchemaTest extends TestCase {

	public function test_breadcrumb_list(): void {
		$node = StoreSchema::breadcrumb_list(
			'https://x.test/shop/boots/#breadcrumb',
			array(
				array(
					'label' => 'Home',
					'url'   => 'https://x.test/',
				),
				array(
					'label' => 'Boots',
					'url'   => '',
				),
			)
		);
		$this->assertSame( 'BreadcrumbList', $node['@type'] );
		$this->assertSame( 'https://x.test/shop/boots/#breadcrumb', $node['@id'] );
		$this->assertSame( array( '@id' => 'https://x.test/' ), $node['itemListElement'][0]['item'] );
		$this->assertSame( 2, $node['itemListElement'][1]['position'] );
		$this->assertArrayNotHasKey( 'item', $node['itemListElement'][1] );
	}

	public function test_item_list(): void {
		$node = StoreSchema::item_list(
			array(
				array(
					'url'  => 'https://x.test/shop/a/',
					'name' => 'A',
				),
			)
		);
		$this->assertSame( 'ItemList', $node['@type'] );
		$this->assertSame(
			array(
				'@type'    => 'ListItem',
				'position' => 1,
				'url'      => 'https://x.test/shop/a/',
				'name'     => 'A',
			),
			$node['itemListElement'][0]
		);
	}

	public function test_product_offer(): void {
		$node = StoreSchema::product(
			array(
				'url'         => 'https://x.test/shop/a/',
				'name'        => 'A <b>shirt</b>',
				'description' => '<p>Soft</p>',
				'sku'         => 'REF1',
				'images'      => array( 'https://x.test/a.jpg' ),
				'brand'       => 'Acme',
				'condition'   => 'used',
				'price'       => 12.5,
				'currency'    => 'EUR',
				'state'       => 'out_of_stock',
				'show_price'  => true,
			)
		);
		$this->assertSame( 'Product', $node['@type'] );
		$this->assertSame( 'A shirt', $node['name'] );
		$this->assertSame( 'Soft', $node['description'] );
		$this->assertSame(
			array(
				'@type' => 'Brand',
				'name'  => 'Acme',
			),
			$node['brand']
		);
		$this->assertSame( '12.50', $node['offers']['price'] );
		$this->assertSame( 'https://schema.org/OutOfStock', $node['offers']['availability'] );
		$this->assertSame( 'https://schema.org/UsedCondition', $node['offers']['itemCondition'] );
	}

	public function test_product_without_price_has_no_offer(): void {
		$node = StoreSchema::product(
			array(
				'url'        => 'u',
				'name'       => 'A',
				'show_price' => false,
			)
		);
		$this->assertArrayNotHasKey( 'offers', $node );
		$this->assertArrayNotHasKey( 'brand', $node );
	}
}
