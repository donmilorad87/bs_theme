<?php
/**
 * Tests for the PostId value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\ValueObjects;

use BlazingSun\ValueObjects\PostId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PostIdTest extends TestCase {

	public function test_constructor_accepts_positive_int(): void {
		$id = new PostId( 42 );
		$this->assertSame( 42, $id->value );
		$this->assertSame( '42', (string) $id );
	}

	public function test_constructor_rejects_zero(): void {
		$this->expectException( InvalidArgumentException::class );
		new PostId( 0 );
	}

	public function test_constructor_rejects_negative(): void {
		$this->expectException( InvalidArgumentException::class );
		new PostId( -1 );
	}

	public function test_try_from_int(): void {
		$this->assertSame( 7, PostId::try_from( 7 )?->value );
	}

	public function test_try_from_numeric_string(): void {
		$this->assertSame( 7, PostId::try_from( '7' )?->value );
	}

	public function test_try_from_null_returns_null(): void {
		$this->assertNull( PostId::try_from( null ) );
	}

	public function test_try_from_zero_returns_null(): void {
		$this->assertNull( PostId::try_from( 0 ) );
	}

	public function test_try_from_negative_returns_null(): void {
		$this->assertNull( PostId::try_from( -5 ) );
	}

	public function test_try_from_non_numeric_returns_null(): void {
		$this->assertNull( PostId::try_from( 'abc' ) );
	}

	public function test_equals(): void {
		$a = new PostId( 1 );
		$b = new PostId( 1 );
		$c = new PostId( 2 );
		$this->assertTrue( $a->equals( $b ) );
		$this->assertFalse( $a->equals( $c ) );
	}
}
