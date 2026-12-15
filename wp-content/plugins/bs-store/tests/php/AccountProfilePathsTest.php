<?php
/**
 * Tests of Service\AccountProfilePaths: store account pages <-> theme profile addresses.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\AccountProfilePaths;
use PHPUnit\Framework\TestCase;

final class AccountProfilePathsTest extends TestCase {

	public function test_store_sections_become_profile_paths(): void {
		$this->assertSame( array( '', array() ), AccountProfilePaths::to_profile( '', array() ) );
		$this->assertSame( array( 'orders', array() ), AccountProfilePaths::to_profile( 'orders', array() ) );
		$this->assertSame( array( 'identity', array( 'bs_store_notice' => 'saved' ) ), AccountProfilePaths::to_profile( 'identity', array( 'bs_store_notice' => 'saved' ) ) );
		$this->assertSame( array( 'credit-slips', array() ), AccountProfilePaths::to_profile( 'credit-slips', array() ) );
	}

	public function test_ids_move_into_the_path_and_other_arguments_stay(): void {
		$this->assertSame(
			array( 'orders/12', array( 'bs_store_notice' => 'sent' ) ),
			AccountProfilePaths::to_profile(
				'order',
				array(
					'id_order'        => 12,
					'bs_store_notice' => 'sent',
				)
			)
		);
		$this->assertSame( array( 'addresses/7', array() ), AccountProfilePaths::to_profile( 'address', array( 'id_address' => '7' ) ) );
		$this->assertSame( array( 'addresses/new', array( 'back' => 'checkout' ) ), AccountProfilePaths::to_profile( 'address', array( 'back' => 'checkout' ) ) );
		$this->assertSame( array( 'orders', array() ), AccountProfilePaths::to_profile( 'order', array() ), 'an order page without an order is the history' );
	}

	public function test_profile_paths_become_store_routes(): void {
		$this->assertSame( array( 'account_orders', 0, 0 ), AccountProfilePaths::from_profile( 'orders', array() ) );
		$this->assertSame( array( 'account_order', 12, 0 ), AccountProfilePaths::from_profile( 'orders', array( '12' ) ) );
		$this->assertSame( array( 'account_addresses', 0, 0 ), AccountProfilePaths::from_profile( 'addresses', array() ) );
		$this->assertSame( array( 'account_address', 0, 0 ), AccountProfilePaths::from_profile( 'addresses', array( 'new' ) ) );
		$this->assertSame( array( 'account_address', 0, 7 ), AccountProfilePaths::from_profile( 'addresses', array( '7' ) ) );
		$this->assertSame( array( 'account_slips', 0, 0 ), AccountProfilePaths::from_profile( 'credit-slips', array() ) );
		$this->assertSame( array( 'account_vouchers', 0, 0 ), AccountProfilePaths::from_profile( 'vouchers', array() ) );
		$this->assertSame( array( 'account_returns', 0, 0 ), AccountProfilePaths::from_profile( 'returns', array() ) );
	}

	public function test_other_profile_paths_are_not_store_pages(): void {
		$this->assertNull( AccountProfilePaths::from_profile( 'orders', array( 'abc' ) ) );
		$this->assertNull( AccountProfilePaths::from_profile( 'orders', array( '0' ) ) );
		$this->assertNull( AccountProfilePaths::from_profile( 'orders', array( '12', 'x' ) ) );
		$this->assertNull( AccountProfilePaths::from_profile( 'vouchers', array( '3' ) ) );
		$this->assertNull( AccountProfilePaths::from_profile( 'identity', array() ), 'the theme shows that one' );
		$this->assertNull( AccountProfilePaths::from_profile( 'nothing', array() ) );
	}

	public function test_every_section_has_a_route_the_store_knows(): void {
		foreach ( array_keys( AccountProfilePaths::SECTIONS ) as $section ) {
			$this->assertNotNull( AccountProfilePaths::from_profile( $section, array() ), $section );
		}
	}
}
