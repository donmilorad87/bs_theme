<?php
/**
 * Tests for the order status and physical store model rules.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Model\OrderState;
use BlazingSun\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use wpdb;

final class OrderStateTest extends TestCase {

	private wpdb $db;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global; the test swaps in its in-memory stand-in.
		$GLOBALS['wpdb'] = $this->db;
	}

	public function testUnremovableStatusIsNotDeleted(): void {
		$state = new OrderState(
			array(
				'id_order_state' => 1,
				'name'           => 'Payment accepted',
				'unremovable'    => 1,
			)
		);

		$this->assertFalse( $state->delete() );
		$this->assertSame( array(), $this->db->calls );
	}

	public function testOwnStatusIsSoftDeleted(): void {
		$state = new OrderState(
			array(
				'id_order_state' => 20,
				'name'           => 'Waiting for the courier',
			)
		);

		$this->assertTrue( $state->delete() );
		$this->assertSame( 'update', $this->db->calls[0][0] );
		$this->assertSame( array( 'deleted' => 1 ), $this->db->calls[0][1][1] );
	}

	public function testStoreChecksEmailAndCoordinates(): void {
		$store = new Store(
			array(
				'id_country' => 1,
				'name'       => 'Downtown',
				'address1'   => 'Main street 1',
				'city'       => 'Novi Sad',
				'email'      => 'not-an-email',
				'latitude'   => '91',
				'longitude'  => '-181',
			)
		);
		$this->assertSame(
			array(
				'email'     => 'invalid',
				'latitude'  => 'invalid',
				'longitude' => 'invalid',
			),
			$store->validate()
		);

		$store->set( 'email', 'shop@example.com' );
		$store->set( 'latitude', '45,2671' );
		$store->set( 'longitude', '19.8335' );
		$this->assertSame( array(), $store->validate() );
	}
}
