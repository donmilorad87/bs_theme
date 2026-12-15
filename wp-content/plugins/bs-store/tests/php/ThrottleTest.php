<?php
/**
 * Tests of Service\Throttle::count(): the attempt counter behind the guest tracking and upload limits.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Service\Throttle;
use PHPUnit\Framework\TestCase;

final class ThrottleTest extends TestCase {

	public function test_allows_up_to_the_limit_then_refuses(): void {
		$state = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			list( $allowed, $state ) = Throttle::count( $state, 'k', 1000, 3, 60 );
			$this->assertTrue( $allowed, 'attempt ' . $i );
		}
		list( $allowed, $state ) = Throttle::count( $state, 'k', 1001, 3, 60 );
		$this->assertFalse( $allowed );
		$this->assertSame( 3, $state['k'][0], 'a refused attempt is not counted' );
	}

	public function test_window_starts_at_the_first_attempt_and_ends(): void {
		list( , $state )        = Throttle::count( array(), 'k', 1000, 1, 60 );
		list( $allowed, )       = Throttle::count( $state, 'k', 1059, 1, 60 );
		list( $later, $state2 ) = Throttle::count( $state, 'k', 1060, 1, 60 );
		$this->assertFalse( $allowed );
		$this->assertTrue( $later );
		$this->assertSame( array( 1, 1120 ), $state2['k'] );
	}

	public function test_keys_are_counted_apart_and_expired_ones_dropped(): void {
		list( , $state )   = Throttle::count( array(), 'a', 1000, 1, 60 );
		list( $b, $state ) = Throttle::count( $state, 'b', 1100, 1, 60 );
		$this->assertTrue( $b );
		$this->assertArrayNotHasKey( 'a', $state );
	}

	public function test_state_is_capped(): void {
		$state = array();
		for ( $i = 0; $i < Throttle::MAX_KEYS + 5; $i++ ) {
			$state[ 'k' . $i ] = array( 1, 5000 );
		}
		list( , $state ) = Throttle::count( $state, 'new', 1000, 1, 60 );
		$this->assertCount( Throttle::MAX_KEYS, $state );
		$this->assertArrayHasKey( 'new', $state );
	}

	public function test_broken_entries_are_ignored(): void {
		list( $allowed, $state ) = Throttle::count( array( 'k' => 'junk' ), 'k', 1000, 1, 60 );
		$this->assertTrue( $allowed );
		$this->assertSame( array( 1, 1060 ), $state['k'] );
	}
}
