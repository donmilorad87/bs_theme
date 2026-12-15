<?php
/**
 * Tests for the Warehouse rules: no delete and no change of valuation or currency while it holds stock.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\Warehouse;
use PHPUnit\Framework\TestCase;
use wpdb;

final class WarehouseTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	private function warehouse( string $type = 'WA' ): Warehouse {
		return new Warehouse(
			array(
				'id_warehouse'    => 3,
				'reference'       => 'W1',
				'name'            => 'Main',
				'id_currency'     => 1,
				'management_type' => $type,
			)
		);
	}

	public function testUnknownValuationIsRefused(): void {
		$this->db->results[] = '0'; // Holds nothing.
		$this->assertSame( 'invalid', $this->warehouse( 'XYZ' )->validate()['management_type'] ?? '' );
	}

	public function testDeleteRefusedWhileItHoldsStock(): void {
		$this->db->results[] = '4';
		$this->assertFalse( $this->warehouse()->delete() );
		$this->assertSame( array(), array_filter( $this->db->calls, static fn( array $c ): bool => 'get_var' !== $c[0] ) );
	}

	public function testEmptyWarehouseIsDeleted(): void {
		$this->db->results[] = '0';
		$this->assertTrue( $this->warehouse()->delete() );
	}

	public function testValuationCannotChangeWhileItHoldsStock(): void {
		$this->db->results[] = '4'; // Holds stock.
		$this->db->results[] = array(
			'id_warehouse'    => '3',
			'management_type' => 'WA',
			'id_currency'     => '1',
		);
		$errors              = $this->warehouse( 'FIFO' )->validate();
		$this->assertSame( 'invalid', $errors['management_type'] ?? '' );
	}
}
