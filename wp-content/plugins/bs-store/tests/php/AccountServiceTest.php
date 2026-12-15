<?php
/**
 * Tests that a customer only ever reaches their own orders and addresses.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\AccountService;
use BlazingSun\Store\Service\Configuration;
use PHPUnit\Framework\TestCase;
use wpdb;

final class AccountServiceTest extends TestCase {

	private wpdb $db;

	private AccountService $service;

	protected function setUp(): void {
		$this->db = new wpdb();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the models read the global database object; the test swaps in the scripted one.
		$GLOBALS['wpdb'] = $this->db;
		$this->service   = new AccountService( $this->db, new Configuration( $this->db ) );
	}

	public function testOrderOfAnotherCustomerIsNotFound(): void {
		$this->db->results = array(
			array(
				'id_order'    => 9,
				'id_customer' => 5,
			),
		);
		$this->assertNull( $this->service->order( 6, 9 ) );
	}

	public function testOwnOrderIsFound(): void {
		$this->db->results = array(
			array(
				'id_order'    => 9,
				'id_customer' => 5,
			),
		);
		$this->assertSame( 9, $this->service->order( 5, 9 )?->id() );
	}

	public function testNobodyAndBadIdsReadNothing(): void {
		$this->assertNull( $this->service->order( 0, 9 ) );
		$this->assertNull( $this->service->address( 5, 0 ) );
		$this->assertSame( array(), $this->service->orders( 0 ) );
		$this->assertSame( array(), $this->db->calls, 'no query at all' );
	}

	public function testDeletedOrForeignAddressIsNotFound(): void {
		$this->db->results = array(
			array(
				'id_address'  => 3,
				'id_customer' => 5,
				'deleted'     => 1,
			),
			array(
				'id_address'  => 3,
				'id_customer' => 7,
			),
		);
		$this->assertNull( $this->service->address( 5, 3 ), 'deleted' );
		$this->assertNull( $this->service->address( 5, 3 ), 'another customer' );
	}

	public function testForeignAddressIsNeitherChangedNorDeleted(): void {
		$this->db->results = array(
			array(
				'id_address'  => 3,
				'id_customer' => 7,
			),
			array(
				'id_address'  => 3,
				'id_customer' => 7,
			),
		);
		$result            = $this->service->save_address( 5, 3, array( 'city' => 'Novi Sad' ) );
		$this->assertNull( $result['address'] );
		$this->assertArrayHasKey( 'address', $result['errors'] );
		$this->assertFalse( $this->service->delete_address( 5, 3 ) );
		$writes = array_filter( $this->db->calls, static fn( array $call ): bool => in_array( $call[0], array( 'insert', 'update', 'delete' ), true ) );
		$this->assertSame( array(), $writes );
	}

	public function testListsDropRowsOfOtherCustomers(): void {
		$this->db->results = array(
			1,
			array(
				array(
					'id_order'    => 1,
					'id_customer' => 5,
				),
				array(
					'id_order'    => 2,
					'id_customer' => 6,
				),
			),
		);
		$orders            = $this->service->orders( 5 );
		$this->assertSame( array( 1 ), array_map( static fn( $order ): int => $order->id(), $orders ) );
	}

	public function testIdentityFormWithoutNameFieldsKeepsTheNames(): void {
		// The profile page edits the name with the theme's own form; the store's fields come without it.
		// A refused date keeps the row from being saved (saving reaches WordPress users), the values are set anyway.
		$customer = new \BlazingSun\Store\Model\Customer(
			array(
				'id_customer' => 4,
				'firstname'   => 'Ana',
				'lastname'    => 'Kovač',
				'email'       => 'ana@example.org',
			)
		);

		$errors = $this->service->save_identity(
			$customer,
			array(
				'newsletter' => '1',
				'birthday'   => '2999-01-01',
			)
		);

		$this->assertSame( array( 'birthday' ), array_keys( $errors ) );
		$this->assertSame( 'Ana', $customer->get( 'firstname' ) );
		$this->assertSame( 'Kovač', $customer->get( 'lastname' ) );
		$this->assertSame( 1, $customer->get( 'newsletter' ) );
	}

	public function testBirthdayMustBeARealPastDate(): void {
		$this->assertTrue( AccountService::is_past_date( '1990-02-28', '2026-12-08' ) );
		$this->assertFalse( AccountService::is_past_date( '1990-02-30', '2026-12-08' ) );
		$this->assertFalse( AccountService::is_past_date( '2030-01-01', '2026-12-08' ) );
		$this->assertFalse( AccountService::is_past_date( '12/05/1990', '2026-12-08' ) );
	}
}
