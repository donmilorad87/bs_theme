<?php
/**
 * Tests for StockService: the pure rules (shop scope, ordering when out of stock, packs) and the queries it sends.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ShopContext;
use BlazingSun\Store\Service\StockService;
use PHPUnit\Framework\TestCase;
use wpdb;

final class StockServiceTest extends TestCase {

	public function testSharedStockIsKeyedByShopGroup(): void {
		$this->assertSame(
			array(
				'id_shop'       => 0,
				'id_shop_group' => 2,
			),
			StockService::scope( true, 3, 2 )
		);
		$this->assertSame(
			array(
				'id_shop'       => 3,
				'id_shop_group' => 0,
			),
			StockService::scope( false, 3, 2 )
		);
	}

	public function testOutOfStockPolicy(): void {
		$this->assertFalse( StockService::allows_backorders( StockService::OUT_OF_STOCK_DENY, true ) );
		$this->assertTrue( StockService::allows_backorders( StockService::OUT_OF_STOCK_ALLOW, false ) );
		$this->assertTrue( StockService::allows_backorders( StockService::OUT_OF_STOCK_DEFAULT, true ) );
		$this->assertFalse( StockService::allows_backorders( StockService::OUT_OF_STOCK_DEFAULT, false ) );
		// An unknown value is treated like the store default, as in thirty bees.
		$this->assertFalse( StockService::allows_backorders( 9, false ) );
	}

	public function testCanOrder(): void {
		// Stock not tracked: always.
		$this->assertTrue( StockService::can_order( false, 0, 5, false ) );
		$this->assertTrue( StockService::can_order( true, 5, 5, false ) );
		$this->assertFalse( StockService::can_order( true, 4, 5, false ) );
		$this->assertTrue( StockService::can_order( true, 4, 5, true ) );
		$this->assertFalse( StockService::can_order( true, 10, 0, true ), 'nothing wanted' );
	}

	public function testPackStockTypeFallsBackToTheStoreSetting(): void {
		$this->assertSame( StockService::PACK_PRODUCTS, StockService::pack_stock_type( StockService::PACK_PRODUCTS, StockService::PACK_BOTH ) );
		$this->assertSame( StockService::PACK_BOTH, StockService::pack_stock_type( StockService::PACK_DEFAULT, StockService::PACK_BOTH ) );
		$this->assertSame( StockService::PACK_ONLY, StockService::pack_stock_type( StockService::PACK_DEFAULT, 7 ) );
	}

	public function testPackSaleChanges(): void {
		$items = array(
			array( 11, 0, 2 ),
			array( 12, 5, 1 ),
		);
		$this->assertSame(
			array(
				'pack'  => -3,
				'items' => array(),
			),
			StockService::pack_changes( StockService::PACK_ONLY, -3, $items )
		);
		$this->assertSame(
			array(
				'pack'  => 0,
				'items' => array( array( 11, 0, -6 ), array( 12, 5, -3 ) ),
			),
			StockService::pack_changes( StockService::PACK_PRODUCTS, -3, $items )
		);
		$this->assertSame(
			array(
				'pack'  => 2,
				'items' => array( array( 11, 0, 4 ), array( 12, 5, 2 ) ),
			),
			StockService::pack_changes( StockService::PACK_BOTH, 2, $items )
		);
	}

	public function testPacksThatCanStillBeMade(): void {
		$this->assertSame( 3, StockService::packs_possible( 7, 2 ) );
		$this->assertSame( 0, StockService::packs_possible( -4, 2 ) );
		$this->assertSame( 0, StockService::packs_possible( 5, 0 ) );
	}

	public function testUpdateQuantityIsOneAtomicStatement(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = null; // Not a pack: no pack rows.
		$db->results[]   = array(); // No pack contains it.
		$service         = $this->service( $db );

		$this->assertTrue( $service->update_quantity( 4, 0, -2 ) );
		$update = array_values( array_filter( $db->calls, static fn( array $c ): bool => 'query' === $c[0] && str_contains( $c[1], 'quantity = quantity + %d' ) ) );
		$this->assertCount( 1, $update );
		$this->assertStringContainsString( '-2', $update[0][1] );
		$this->assertStringContainsString( '"wp_bs_store_stock_available"', $update[0][1] );
	}

	public function testSetQuantityRefusedWhenItDependsOnWarehouses(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = '1'; // depends_on_stock.
		$this->assertFalse( $this->service( $db )->set_quantity( 4, 0, 10 ) );
	}

	public function testIsAvailableReadsQuantityAndPolicy(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = '2'; // quantity.
		$db->results[]   = '1'; // out_of_stock = allow.
		$this->assertTrue( $this->service( $db, array( 'BS_STOCK_MANAGEMENT' => '1' ) )->is_available( 4, 0, 5 ) );

		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = '2';
		$db->results[]   = '0';
		$this->assertFalse( $this->service( $db, array( 'BS_STOCK_MANAGEMENT' => '1' ) )->is_available( 4, 0, 5 ) );
	}

	public function testAnExtensionDecidesForItsOwnProducts(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_stock_is_available'] = array(
			static fn( $available, int $id_product, int $ipa, int $wanted ) => 9 === $id_product ? 2 === $wanted : $available,
		);
		try {
			$service = $this->service( $db, array( 'BS_STOCK_MANAGEMENT' => '1' ) );
			$this->assertTrue( $service->is_available( 9, 0, 2 ) );
			$this->assertFalse( $service->is_available( 9, 0, 3 ) );
			$this->assertSame( array(), $db->calls, 'the stock is not read for a product the extension decided' );
			// Null leaves other products to the stock: nothing in stock, ordering out of stock refused.
			$db->results = array( '0', '0' );
			$this->assertFalse( $service->is_available( 4, 0, 1 ) );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_stock_is_available'] );
		}
	}

	/**
	 * Service on the stub database, configuration rows given as name => value.
	 *
	 * @param wpdb                 $db       Stub database.
	 * @param array<string,string> $settings Settings.
	 */
	private function service( wpdb $db, array $settings = array() ): StockService {
		$config_db = new wpdb();
		$rows      = array();
		foreach ( $settings as $name => $value ) {
			$rows[] = array(
				'name'          => $name,
				'value'         => $value,
				'id_shop_group' => '0',
				'id_shop'       => '0',
			);
		}
		$config_db->results[] = $rows;

		return new StockService( $db, new Configuration( $config_db ), ShopContext::resolve( array(), array(), array(), 'example.com', '/' ) );
	}
}
