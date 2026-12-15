<?php
/**
 * Tests for StockManager: weighted average, FIFO / LIFO picking, coverage and the real quantity, with hand-computed cases.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Warehouse;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StockManager;
use PHPUnit\Framework\TestCase;
use wpdb;

final class StockManagerTest extends TestCase {

	public function testWeightedAverage(): void {
		// 10 at 5.00 + 30 at 7.00 = 260 / 40 = 6.50.
		$this->assertSame( 6.5, StockManager::weighted_average( 10, 5.0, 30, 7.0 ) );
		// 3 at 1.00 + 0... nothing in stock: the new price.
		$this->assertSame( 2.25, StockManager::weighted_average( 0, 1.0, 4, 2.25 ) );
		// 1 at 1 + 2 at 2 = 5 / 3 = 1.666667 (six decimals, like the money columns).
		$this->assertSame( 1.666667, StockManager::weighted_average( 1, 1.0, 2, 2.0 ) );
	}

	/**
	 * Three deliveries into two stock rows (two purchase prices). Remaining: 4 (Jan), 5 (Feb), 6 (Mar).
	 *
	 * @return array<int,array{id_stock:int,id_stock_mvt:int,date_add:string,quantity:int}>
	 */
	private function lots(): array {
		return array(
			array(
				'id_stock'     => 2,
				'id_stock_mvt' => 30,
				'date_add'     => '2026-03-01 09:00:00',
				'quantity'     => 6,
			),
			array(
				'id_stock'     => 1,
				'id_stock_mvt' => 10,
				'date_add'     => '2026-01-01 09:00:00',
				'quantity'     => 4,
			),
			array(
				'id_stock'     => 1,
				'id_stock_mvt' => 20,
				'date_add'     => '2026-02-01 09:00:00',
				'quantity'     => 5,
			),
			array(
				'id_stock'     => 1,
				'id_stock_mvt' => 5,
				'date_add'     => '2025-12-01 09:00:00',
				'quantity'     => 0,
			),
		);
	}

	public function testFifoTakesTheOldestDeliveriesFirst(): void {
		$this->assertSame(
			array(
				array(
					'id_stock'     => 1,
					'id_stock_mvt' => 10,
					'quantity'     => 4,
				),
				array(
					'id_stock'     => 1,
					'id_stock_mvt' => 20,
					'quantity'     => 3,
				),
			),
			StockManager::allocate( $this->lots(), 7, 'FIFO' )
		);
	}

	public function testLifoTakesTheNewestDeliveriesFirst(): void {
		$this->assertSame(
			array(
				array(
					'id_stock'     => 2,
					'id_stock_mvt' => 30,
					'quantity'     => 6,
				),
				array(
					'id_stock'     => 1,
					'id_stock_mvt' => 20,
					'quantity'     => 2,
				),
			),
			StockManager::allocate( $this->lots(), 8, 'LIFO' )
		);
	}

	public function testAllocateRefusesMoreThanThereIs(): void {
		$this->assertSame( array(), StockManager::allocate( $this->lots(), 16, 'FIFO' ) );
		$this->assertSame( array(), StockManager::allocate( $this->lots(), 0, 'FIFO' ) );
		$this->assertCount( 3, StockManager::allocate( $this->lots(), 15, 'FIFO' ) );
	}

	public function testSameSecondDeliveriesKeepTheirOrder(): void {
		$lots = array(
			array(
				'id_stock'     => 1,
				'id_stock_mvt' => 9,
				'date_add'     => '2026-01-01 09:00:00',
				'quantity'     => 1,
			),
			array(
				'id_stock'     => 1,
				'id_stock_mvt' => 8,
				'date_add'     => '2026-01-01 09:00:00',
				'quantity'     => 1,
			),
		);
		$this->assertSame( 8, StockManager::allocate( $lots, 1, 'FIFO' )[0]['id_stock_mvt'] );
		$this->assertSame( 9, StockManager::allocate( $lots, 1, 'LIFO' )[0]['id_stock_mvt'] );
	}

	public function testDaysOfStockLeft(): void {
		// 14 sold in 7 days = 2 a day; 9 in stock = 4.5, rounded to 5 days.
		$this->assertSame( 5, StockManager::days_left( 9, 14, 7 ) );
		$this->assertSame( -1, StockManager::days_left( 9, 0, 7 ), 'no sales: unknown' );
		$this->assertSame( 0, StockManager::days_left( 0, 3, 7 ) );
	}

	public function testRealQuantityAddsSupplyOrdersAndSubtractsCustomerOrders(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = '20'; // Physical quantity.
		$manager         = new StockManager(
			$db,
			new Configuration( new wpdb() ),
			static fn( int $product, int $combination, array $warehouses ): int => 3,
			static fn( int $product, int $combination, array $warehouses ): int => 10
		);
		$this->assertSame( 27, $manager->real_quantity( 4, 0, array( 1 ) ) );
	}

	public function testAddingToWeightedAverageStockUpdatesThePrice(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = '1'; // The reason exists.
		$db->results[]   = array(
			array(
				'id_stock'             => '3',
				'id_warehouse'         => '1',
				'id_product'           => '4',
				'id_product_attribute' => '0',
				'physical_quantity'    => '10',
				'usable_quantity'      => '10',
				'price_te'             => '5.000000',
			),
		);
		$manager         = new StockManager( $db, new Configuration( new wpdb() ) );
		$warehouse       = new Warehouse(
			array(
				'id_warehouse'    => 1,
				'management_type' => 'WA',
				'id_currency'     => 1,
			)
		);

		$this->assertTrue( $manager->add_product( 4, 0, $warehouse, 30, 1, 7.0 ) );
		$updates = array_values( array_filter( $db->calls, static fn( array $c ): bool => 'update' === $c[0] ) );
		$this->assertSame( 40, $updates[0][1][1]['physical_quantity'] );
		$this->assertSame( 6.5, $updates[0][1][1]['price_te'] );
		$inserts = array_values( array_filter( $db->calls, static fn( array $c ): bool => 'insert' === $c[0] ) );
		$this->assertSame( 'wp_bs_store_stock_mvt', $inserts[0][1][0] );
		$this->assertSame( 5.0, $inserts[0][1][1]['last_wa'] );
		$this->assertSame( 6.5, $inserts[0][1][1]['current_wa'] );
		$this->assertSame( 1, $inserts[0][1][1]['sign'] );
	}

	public function testRemovingMoreThanTheWarehouseHoldsChangesNothing(): void {
		$db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $db;
		$db->results[]   = '1'; // The reason exists.
		$db->results[]   = array(
			array(
				'id_stock'          => '3',
				'physical_quantity' => '2',
				'usable_quantity'   => '2',
			),
		);
		$manager         = new StockManager( $db, new Configuration( new wpdb() ) );
		$warehouse       = new Warehouse(
			array(
				'id_warehouse'    => 1,
				'management_type' => 'FIFO',
			)
		);

		$this->assertSame( array(), $manager->remove_product( 4, 0, $warehouse, 5, 2 ) );
		$this->assertSame( array(), array_filter( $db->calls, static fn( array $c ): bool => in_array( $c[0], array( 'insert', 'update' ), true ) ) );
	}
}
