<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Cache;

use BlazingSun\Cache\Admin\CacheStatsService;
use BlazingSun\Cache\Backend\MemcachedBackend;
use BlazingSun\Cache\BackendMode;
use BlazingSun\Cache\CacheConfig;
use PHPUnit\Framework\TestCase;

/**
 * Picking a backend must never break the site: a backend that is not
 * installed or not reachable falls back to per-request memory.
 */
final class BackendSelectionTest extends TestCase {

	private function config( BackendMode $mode ): CacheConfig {
		/* 127.0.0.1:1 answers nothing, so every network backend is "down". */
		return new CacheConfig( $mode, '127.0.0.1', 1, '', 0, '127.0.0.1', 1 );
	}

	public function test_none_is_an_alias_for_the_runtime_mode(): void {
		$this->assertSame( BackendMode::Runtime, BackendMode::from_mixed( 'none' ) );
		$this->assertSame( BackendMode::Memcached, BackendMode::from_mixed( ' Memcached ' ) );
		$this->assertSame( BackendMode::Hybrid, BackendMode::from_mixed( 'something-else' ) );
	}

	public function test_none_uses_only_per_request_memory(): void {
		$this->assertSame( 'runtime', $this->config( BackendMode::Runtime )->build_backend()->name() );
	}

	/** @dataProvider network_modes */
	public function test_unreachable_backend_falls_back_to_runtime( BackendMode $mode ): void {
		$backend = $this->config( $mode )->build_backend();

		$this->assertSame( 'runtime', $backend->name() );
		$this->assertTrue( $backend->set( 'k', 'v' ) );
		$this->assertSame( 'v', $backend->get( 'k' ) );
	}

	/** @return array<string, array{BackendMode}> */
	public static function network_modes(): array {
		return array(
			'redis'     => array( BackendMode::Redis ),
			'memcached' => array( BackendMode::Memcached ),
		);
	}

	public function test_unreachable_memcached_fails_soft(): void {
		$backend = new MemcachedBackend( '127.0.0.1', 1 );

		$this->assertFalse( $backend->is_available() );
		$this->assertNull( $backend->get( 'k' ) );
		$this->assertFalse( $backend->set( 'k', 'v' ) );
		$this->assertFalse( $backend->increment( 'k' ) );
		$this->assertFalse( $backend->stats()['available'] );
	}

	public function test_every_mode_is_offered_and_none_is_always_usable(): void {
		$service = new CacheStatsService();
		$usable  = $service->usable_choices( array( 'redis' => array( 'available' => true ) ) );

		$this->assertSame( array_keys( $service->backend_choices() ), array_keys( $usable ) );
		$this->assertEqualsCanonicalizing( array_column( BackendMode::cases(), 'value' ), array_keys( $service->backend_choices() ) );
		$this->assertTrue( $usable['runtime'] );
		$this->assertTrue( $usable['redis'] );
		$this->assertTrue( $usable['hybrid'] );
		$this->assertFalse( $usable['apcu'] );
		$this->assertFalse( $usable['memcached'] );
	}
}
