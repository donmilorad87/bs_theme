<?php
/**
 * Tests of Service\Api\CatalogReader::where(): hidden products never match, filters only narrow.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Api\CatalogReader;
use PHPUnit\Framework\TestCase;

final class CatalogReaderTest extends TestCase {

	public function test_no_group_sees_nothing(): void {
		$this->assertSame( array( '1 = 0', array() ), ( new CatalogReader( new \wpdb() ) )->where( array(), array() ) );
	}

	public function test_base_clause_always_checks_active_visibility_and_groups(): void {
		list( $sql, $params ) = ( new CatalogReader( new \wpdb() ) )->where( array(), array( 1, 1, 3 ) );
		$this->assertStringStartsWith( "p.active = 1 AND p.visibility IN ('both', 'catalog') AND EXISTS (", $sql );
		$this->assertStringContainsString( 'gc.active = 1', $sql );
		$this->assertStringContainsString( 'gg.id_group IN (%d,%d)', $sql );
		$this->assertSame( array( 'wp_bs_store_category_product', 'wp_bs_store_category', 'wp_bs_store_category_group', 1, 3 ), $params );
	}

	public function test_search_uses_search_visibility_and_the_products_product_search_found(): void {
		$db                   = new \wpdb();
		$db->results          = array(
			array(),
			array(),
			array( array( 'id_product' => 4 ) ),
			array(
				array(
					'id_product' => 4,
					'name'       => 'Tin cup',
				),
			),
		);
		list( $sql, $params ) = ( new CatalogReader( $db ) )->where( array( 'q' => 'cup' ), array( 1 ) );
		$this->assertStringContainsString( "p.visibility IN ('both', 'search')", $sql );
		$this->assertStringContainsString( 'p.id_product IN (%d)', $sql );
		$this->assertSame( 4, $params[4] );

		list( $sql ) = ( new CatalogReader( new \wpdb() ) )->where( array( 'q' => 'nothing' ), array( 1 ) );
		$this->assertStringContainsString( '1 = 0', $sql, 'no match, no products' );
	}

	public function test_every_filter_adds_one_clause(): void {
		list( $sql, $params ) = ( new CatalogReader( new \wpdb() ) )->where(
			array(
				'category'     => 5,
				'manufacturer' => 2,
				'price_min'    => 1.5,
				'price_max'    => 9,
				'features'     => array( 7, 8 ),
				'attributes'   => array_fill( 0, 30, 4 ),
			),
			array( 1 )
		);
		// Groups, category, two features, attribute values capped at MAX_VALUES.
		$this->assertSame( 1 + 1 + 2 + CatalogReader::MAX_VALUES, substr_count( $sql, 'EXISTS (' ) );
		foreach ( array( 'p.id_manufacturer = %d', 'p.price >= %f', 'p.price <= %f' ) as $clause ) {
			$this->assertStringContainsString( $clause, $sql );
		}
		$this->assertContains( 5, $params );
		$this->assertContains( 1.5, $params );
		$this->assertStringNotContainsString( '%s', str_replace( array( 'LIKE %s' ), '', $sql ) );
	}

	public function test_single_product_check_accepts_search_only_products_but_not_hidden_ones(): void {
		list( $sql ) = ( new CatalogReader( new \wpdb() ) )->where(
			array(
				'id'  => 9,
				'any' => true,
			),
			array( 1 )
		);
		$this->assertStringContainsString( "p.visibility IN ('both', 'catalog', 'search')", $sql );
		$this->assertStringNotContainsString( 'none', $sql );
		$this->assertStringContainsString( 'p.id_product = %d', $sql );
	}
}
