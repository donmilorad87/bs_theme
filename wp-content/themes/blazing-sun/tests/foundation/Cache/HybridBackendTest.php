<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Cache;

use BlazingSun\Cache\Backend\BackendInterface;
use BlazingSun\Cache\Backend\HybridBackend;
use BlazingSun\Cache\Backend\RuntimeBackend;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * L1 is local to one PHP process group, so its copies must always expire:
 * otherwise a value changed by WP-CLI or another container stays stale
 * until PHP restarts.
 */
final class HybridBackendTest extends TestCase {

	private function expiry_of( RuntimeBackend $backend, string $key ): int {
		$expires = ( new ReflectionProperty( RuntimeBackend::class, 'expires' ) )->getValue( $backend );
		return (int) ( $expires[ $key ] ?? -1 );
	}

	public function test_value_promoted_from_l2_expires_in_l1(): void {
		$l1 = new RuntimeBackend();
		$l2 = new RuntimeBackend();
		$l2->set( 'k', 'v', 3600 );

		$this->assertSame( 'v', ( new HybridBackend( $l1, $l2 ) )->get( 'k' ) );

		$expiry = $this->expiry_of( $l1, 'k' );
		$this->assertGreaterThan( 0, $expiry, 'A promoted copy without expiry lives until PHP restarts.' );
		$this->assertLessThanOrEqual( time() + HybridBackend::L1_MAX_TTL, $expiry );
	}

	public function test_set_without_ttl_still_expires_in_l1_but_not_in_l2(): void {
		$l1 = new RuntimeBackend();
		$l2 = new RuntimeBackend();

		( new HybridBackend( $l1, $l2 ) )->set( 'k', 'v' );

		$this->assertGreaterThan( 0, $this->expiry_of( $l1, 'k' ) );
		$this->assertSame( 0, $this->expiry_of( $l2, 'k' ) );
	}

	public function test_l1_keeps_the_full_ttl_when_l2_is_down(): void {
		$l1   = new RuntimeBackend();
		$down = $this->createStub( BackendInterface::class );
		$down->method( 'set' )->willReturn( false );

		( new HybridBackend( $l1, $down ) )->set( 'k', 'v', 900 );

		$this->assertGreaterThan( time() + HybridBackend::L1_MAX_TTL, $this->expiry_of( $l1, 'k' ) );
	}
}
