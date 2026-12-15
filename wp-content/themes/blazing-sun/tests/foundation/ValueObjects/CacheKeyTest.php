<?php
/**
 * Tests for the CacheKey value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\ValueObjects;

use BlazingSun\ValueObjects\CacheKey;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CacheKeyTest extends TestCase {

	public function test_constructor_accepts_key_and_default_group(): void {
		$key = new CacheKey( 'foo' );
		$this->assertSame( 'foo', $key->key );
		$this->assertSame( 'default', $key->group );
		$this->assertSame( 'default:foo', (string) $key );
	}

	public function test_constructor_accepts_custom_group(): void {
		$key = new CacheKey( 'foo', 'bs_options' );
		$this->assertSame( 'bs_options:foo', (string) $key );
	}

	public function test_constructor_rejects_empty_key(): void {
		$this->expectException( InvalidArgumentException::class );
		new CacheKey( '' );
	}

	public function test_constructor_rejects_empty_group(): void {
		$this->expectException( InvalidArgumentException::class );
		new CacheKey( 'foo', '' );
	}

	public function test_constructor_rejects_overlong_key(): void {
		$this->expectException( InvalidArgumentException::class );
		new CacheKey( str_repeat( 'a', 201 ) );
	}

	public function test_constructor_accepts_max_length_key(): void {
		$key = new CacheKey( str_repeat( 'a', 200 ) );
		$this->assertSame( 200, strlen( $key->key ) );
	}

	public function test_equals(): void {
		$a = new CacheKey( 'foo', 'g1' );
		$b = new CacheKey( 'foo', 'g1' );
		$c = new CacheKey( 'foo', 'g2' );
		$d = new CacheKey( 'bar', 'g1' );
		$this->assertTrue( $a->equals( $b ) );
		$this->assertFalse( $a->equals( $c ) );
		$this->assertFalse( $a->equals( $d ) );
	}
}
