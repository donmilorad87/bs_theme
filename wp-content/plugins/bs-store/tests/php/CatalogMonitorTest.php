<?php
/**
 * Tests for CatalogMonitor: the lists, their queries, paging and the bounded counts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\CatalogMonitor;
use PHPUnit\Framework\TestCase;
use wpdb;

final class CatalogMonitorTest extends TestCase {

	public function testEveryListHasATitle(): void {
		$this->assertSame(
			array( 'empty_categories', 'combinations_no_stock', 'no_stock', 'disabled', 'no_images', 'no_description', 'no_price' ),
			array_keys( CatalogMonitor::lists() )
		);
	}

	public function testPageOfDisabledProducts(): void {
		$db          = new wpdb();
		$db->results = array(
			3,
			array(
				array(
					'id'        => '4',
					'reference' => 'R4',
					'name'      => 'Shirt',
					'active'    => '0',
				),
			),
		);
		$page        = ( new CatalogMonitor( $db ) )->page( 'disabled', 2, 20 );
		$this->assertSame( 3, $page['total'] );
		$this->assertSame(
			array(
				array(
					'id'        => 4,
					'reference' => 'R4',
					'name'      => 'Shirt',
					'active'    => 0,
				),
			),
			$page['rows']
		);
		$this->assertStringContainsString( 'p.active = 0', $db->calls[1][1] );
		$this->assertStringContainsString( 'LIMIT %d OFFSET %d', $db->calls[1][1] );
		$this->assertStringEndsWith( ',20,20]', $db->calls[1][1], 'page 2 starts after 20 rows' );
		$this->assertStringContainsString( 'LIMIT %d', $db->calls[0][1], 'the count stops at a limit' );
	}

	public function testEmptyCategoriesLeaveOutRootAndHome(): void {
		$db          = new wpdb();
		$db->results = array( 0, array() );
		( new CatalogMonitor( $db ) )->page( 'empty_categories', 1, 20 );
		$this->assertStringContainsString( 'wp_bs_store_category', $db->calls[1][1] );
		$this->assertStringContainsString( 'c.id_parent > 0 AND c.is_root_category = 0', $db->calls[1][1] );
	}

	public function testUnknownListIsEmptyWithoutQuery(): void {
		$db = new wpdb();
		$this->assertSame(
			array(
				'rows'  => array(),
				'total' => 0,
			),
			( new CatalogMonitor( $db ) )->page( 'drop table', 1, 20 )
		);
		$this->assertSame( array(), $db->calls );
	}
}
