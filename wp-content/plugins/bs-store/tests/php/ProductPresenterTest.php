<?php
/**
 * Tests of the pure rules of Service\ProductPresenter: availability, "new", reduction badge.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\ProductPresenter;
use PHPUnit\Framework\TestCase;

final class ProductPresenterTest extends TestCase {

	private const TEXTS = array(
		'now'       => '',
		'later'     => '',
		'in_stock'  => 'In stock',
		'backorder' => 'Available to order',
		'out'       => 'Out of stock',
	);

	public function test_in_stock(): void {
		$this->assertSame(
			array(
				'state'     => 'in_stock',
				'text'      => 'In stock',
				'orderable' => true,
			),
			ProductPresenter::availability( true, 10, true, false, 3, self::TEXTS )
		);
	}

	public function test_product_text_wins_over_the_store_label(): void {
		$texts        = self::TEXTS;
		$texts['now'] = 'Ships today';
		$this->assertSame( 'Ships today', ProductPresenter::availability( true, 10, true, false, 3, $texts )['text'] );
	}

	public function test_last_items(): void {
		$this->assertSame( 'last_items', ProductPresenter::availability( true, 2, true, false, 3, self::TEXTS )['state'] );
	}

	public function test_backorder(): void {
		$this->assertSame(
			array(
				'state'     => 'backorder',
				'text'      => 'Available to order',
				'orderable' => true,
			),
			ProductPresenter::availability( true, 0, true, true, 3, self::TEXTS )
		);
	}

	public function test_out_of_stock(): void {
		$this->assertSame(
			array(
				'state'     => 'out_of_stock',
				'text'      => 'Out of stock',
				'orderable' => false,
			),
			ProductPresenter::availability( true, 0, true, false, 3, self::TEXTS )
		);
	}

	public function test_without_stock_management_everything_is_in_stock(): void {
		$this->assertTrue( ProductPresenter::availability( true, 0, false, false, 3, self::TEXTS )['orderable'] );
	}

	public function test_not_for_sale(): void {
		$result = ProductPresenter::availability( false, 50, true, false, 3, self::TEXTS );
		$this->assertSame( 'unavailable', $result['state'] );
		$this->assertFalse( $result['orderable'] );
	}

	public function test_is_new(): void {
		$this->assertTrue( ProductPresenter::is_new( '2026-12-01 10:00:00', 20, '2026-12-08 10:00:00' ) );
		$this->assertFalse( ProductPresenter::is_new( '2026-11-01 10:00:00', 20, '2026-12-08 10:00:00' ) );
		$this->assertFalse( ProductPresenter::is_new( '0000-00-00 00:00:00', 20, '2026-12-08 10:00:00' ) );
		$this->assertFalse( ProductPresenter::is_new( '2026-12-07 10:00:00', 0, '2026-12-08 10:00:00' ) );
	}

	public function test_reduction_label(): void {
		$format = static fn( float $amount ): string => number_format( $amount, 2 ) . ' EUR';
		$this->assertSame(
			'-20%',
			ProductPresenter::reduction_label(
				array(
					'reduction_type' => 'percentage',
					'reduction'      => '0.200000',
				),
				5.0,
				$format
			)
		);
		$this->assertSame(
			'-5.00 EUR',
			ProductPresenter::reduction_label(
				array(
					'reduction_type' => 'amount',
					'reduction'      => '5',
				),
				5.0,
				$format
			)
		);
		$this->assertSame( '', ProductPresenter::reduction_label( null, 0.0, $format ) );
		$this->assertSame(
			'',
			ProductPresenter::reduction_label(
				array(
					'reduction_type' => 'amount',
					'reduction'      => '0',
				),
				0.0,
				$format
			)
		);
	}
}
