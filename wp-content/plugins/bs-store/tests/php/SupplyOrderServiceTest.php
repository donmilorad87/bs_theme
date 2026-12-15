<?php
/**
 * Tests for SupplyOrderService: line and order prices, which states may follow, and the state after a receipt.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\SupplyOrderService;
use PHPUnit\Framework\TestCase;

final class SupplyOrderServiceTest extends TestCase {

	public function testLinePrices(): void {
		// 12 × 2.50 = 30.00; 10 % off = 3.00 → 27.00; 20 % tax = 5.40 → 32.40.
		$this->assertSame(
			array(
				'price_te'                      => 30.0,
				'discount_value_te'             => 3.0,
				'price_with_discount_te'        => 27.0,
				'tax_value'                     => 5.4,
				'price_ti'                      => 32.4,
				'price_with_order_discount_te'  => 27.0,
				'tax_value_with_order_discount' => 5.4,
				'tax_rate'                      => 20.0,
			),
			SupplyOrderService::line_prices( 2.5, 12, 10.0, 20.0 )
		);
	}

	public function testOrderDiscountIsSpreadOverTheLines(): void {
		$lines  = array(
			SupplyOrderService::line_prices( 2.5, 12, 10.0, 20.0 ), // 27.00 excl.
			SupplyOrderService::line_prices( 10.0, 3, 0.0, 10.0 ), // 30.00 excl.
		);
		$totals = SupplyOrderService::order_totals( $lines, 5.0 );

		// 27 → 25.65 (tax 5.13); 30 → 28.50 (tax 2.85).
		$this->assertSame( 25.65, $totals['lines'][0]['price_with_order_discount_te'] );
		$this->assertSame( 2.85, $totals['lines'][1]['tax_value_with_order_discount'] );
		$this->assertSame( 57.0, $totals['total_te'] );
		$this->assertSame( 54.15, $totals['total_with_discount_te'] );
		$this->assertSame( 2.85, $totals['discount_value_te'] );
		$this->assertSame( 7.98, $totals['total_tax'] );
		$this->assertSame( 62.13, $totals['total_ti'] );
	}

	/**
	 * The six thirty bees states.
	 *
	 * @return array<int,array<string,int>>
	 */
	private function states(): array {
		$flags = array(
			1 => array( 0, 1, 0, 0, 0 ),
			2 => array( 1, 0, 0, 0, 0 ),
			3 => array( 0, 0, 0, 1, 0 ),
			4 => array( 0, 0, 1, 1, 0 ),
			5 => array( 0, 0, 1, 0, 1 ),
			6 => array( 0, 0, 0, 0, 1 ),
		);
		$rows  = array();
		foreach ( $flags as $id => $f ) {
			$rows[] = array(
				'id_supply_order_state' => $id,
				'delivery_note'         => $f[0],
				'editable'              => $f[1],
				'receipt_state'         => $f[2],
				'pending_receipt'       => $f[3],
				'enclosed'              => $f[4],
			);
		}

		return $rows;
	}

	public function testNextStates(): void {
		$this->assertSame( array( 2, 5, 6 ), SupplyOrderService::next_states( 1, $this->states() ) );
		$this->assertSame( array( 3, 4, 5, 6 ), SupplyOrderService::next_states( 2, $this->states() ) );
		$this->assertSame( array( 4, 5, 6 ), SupplyOrderService::next_states( 3, $this->states() ) );
		$this->assertSame( array( 3, 5, 6 ), SupplyOrderService::next_states( 4, $this->states() ) );
		// Closed orders (received completely, cancelled) stay closed.
		$this->assertSame( array(), SupplyOrderService::next_states( 5, $this->states() ) );
		$this->assertSame( array(), SupplyOrderService::next_states( 6, $this->states() ) );
		$this->assertSame( array(), SupplyOrderService::next_states( 99, $this->states() ) );
	}

	public function testStateAfterReceipt(): void {
		$this->assertSame( 4, SupplyOrderService::state_after_receipt( array( array( 10, 4 ), array( 2, 2 ) ) ) );
		$this->assertSame( 5, SupplyOrderService::state_after_receipt( array( array( 10, 10 ), array( 2, 3 ) ) ) );
	}
}
