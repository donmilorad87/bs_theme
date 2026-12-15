<?php
/**
 * Tests for the Iso2Code value object.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\ValueObjects;

use BlazingSun\ValueObjects\Iso2Code;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class Iso2CodeTest extends TestCase {

	public function test_constructor_accepts_two_letter_code(): void {
		$code = new Iso2Code( 'en' );
		$this->assertSame( 'en', $code->value );
		$this->assertSame( 'en', (string) $code );
	}

	public function test_constructor_accepts_three_letter_code(): void {
		$code = new Iso2Code( 'srp' );
		$this->assertSame( 'srp', $code->value );
	}

	public function test_constructor_rejects_empty_string(): void {
		$this->expectException( InvalidArgumentException::class );
		new Iso2Code( '' );
	}

	public function test_constructor_rejects_uppercase(): void {
		$this->expectException( InvalidArgumentException::class );
		new Iso2Code( 'EN' );
	}

	public function test_constructor_rejects_digits(): void {
		$this->expectException( InvalidArgumentException::class );
		new Iso2Code( 'e1' );
	}

	public function test_constructor_rejects_too_short(): void {
		$this->expectException( InvalidArgumentException::class );
		new Iso2Code( 'a' );
	}

	public function test_constructor_rejects_too_long(): void {
		$this->expectException( InvalidArgumentException::class );
		new Iso2Code( 'abcd' );
	}

	public function test_try_from_returns_instance_for_valid_input(): void {
		$code = Iso2Code::try_from( 'EN' );
		$this->assertNotNull( $code );
		$this->assertSame( 'en', $code->value );
	}

	public function test_try_from_trims_and_lowercases(): void {
		$code = Iso2Code::try_from( '  Sr  ' );
		$this->assertNotNull( $code );
		$this->assertSame( 'sr', $code->value );
	}

	public function test_try_from_returns_null_for_null(): void {
		$this->assertNull( Iso2Code::try_from( null ) );
	}

	public function test_try_from_returns_null_for_empty(): void {
		$this->assertNull( Iso2Code::try_from( '' ) );
	}

	public function test_try_from_returns_null_for_garbage(): void {
		$this->assertNull( Iso2Code::try_from( '12' ) );
		$this->assertNull( Iso2Code::try_from( 'abcd' ) );
	}

	public function test_equals_compares_by_value(): void {
		$a = new Iso2Code( 'en' );
		$b = new Iso2Code( 'en' );
		$c = new Iso2Code( 'sr' );
		$this->assertTrue( $a->equals( $b ) );
		$this->assertFalse( $a->equals( $c ) );
	}
}
