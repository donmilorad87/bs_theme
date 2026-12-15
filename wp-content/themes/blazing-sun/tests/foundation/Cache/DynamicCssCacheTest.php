<?php
/**
 * Tests for DynamicCssCache.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Cache;

use BlazingSun\Cache\DynamicCssCache;
use PHPUnit\Framework\TestCase;

final class DynamicCssCacheTest extends TestCase {

	private DynamicCssCache $cache;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_transients']    = array();
		$GLOBALS['bs_test_transient_ttl'] = array();
		$this->cache                      = new DynamicCssCache();
	}

	public function test_read_returns_null_when_cache_empty(): void {
		$this->assertNull( $this->cache->read() );
	}

	public function test_write_then_read_returns_value(): void {
		$this->cache->write( 'body{color:red}' );
		$this->assertSame( 'body{color:red}', $this->cache->read() );
	}

	public function test_write_returns_true(): void {
		$this->assertTrue( $this->cache->write( 'x' ) );
	}

	public function test_invalidate_clears_cached_value(): void {
		$this->cache->write( 'x' );
		$this->cache->invalidate();
		$this->assertNull( $this->cache->read() );
	}

	public function test_invalidate_on_empty_cache_is_safe(): void {
		$this->cache->invalidate();
		$this->assertNull( $this->cache->read() );
	}

	public function test_overwrite_replaces_prior_value(): void {
		$this->cache->write( 'first' );
		$this->cache->write( 'second' );
		$this->assertSame( 'second', $this->cache->read() );
	}
}
