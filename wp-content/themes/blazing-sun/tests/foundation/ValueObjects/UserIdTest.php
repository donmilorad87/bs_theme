<?php
/**
 * Tests for the UserId value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\ValueObjects;

use BlazingSun\ValueObjects\UserId;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class UserIdTest extends TestCase {

	public function test_constructor_accepts_positive_int(): void {
		$id = new UserId( 99 );
		$this->assertSame( 99, $id->value );
		$this->assertSame( '99', (string) $id );
	}

	public function test_constructor_rejects_zero(): void {
		$this->expectException( InvalidArgumentException::class );
		new UserId( 0 );
	}

	public function test_constructor_rejects_negative(): void {
		$this->expectException( InvalidArgumentException::class );
		new UserId( -42 );
	}

	public function test_try_from_int_string_and_null(): void {
		$this->assertSame( 3, UserId::try_from( 3 )?->value );
		$this->assertSame( 3, UserId::try_from( '3' )?->value );
		$this->assertNull( UserId::try_from( null ) );
		$this->assertNull( UserId::try_from( 0 ) );
		$this->assertNull( UserId::try_from( '0' ) );
		$this->assertNull( UserId::try_from( 'xyz' ) );
	}

	public function test_equals(): void {
		$a = new UserId( 1 );
		$b = new UserId( 1 );
		$c = new UserId( 2 );
		$this->assertTrue( $a->equals( $b ) );
		$this->assertFalse( $a->equals( $c ) );
	}
}
