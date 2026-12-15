<?php
/**
 * Tests for ThemeModReader.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Css;

use BlazingSun\Css\ThemeModReader;
use PHPUnit\Framework\TestCase;

final class ThemeModReaderTest extends TestCase {

	private ThemeModReader $reader;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_options'] = array();
		$this->reader               = new ThemeModReader();
	}

	public function test_returns_default_when_unset(): void {
		$this->assertSame( '#000', $this->reader->string( 'absent', '#000' ) );
		$this->assertTrue( $this->reader->bool( 'absent', true ) );
		$this->assertSame( 12, $this->reader->int( 'absent', 12 ) );
	}

	public function test_string_returns_stored_value(): void {
		$GLOBALS['bs_test_options']['theme_mod_primary'] = '#FF6B35';
		$this->assertSame( '#FF6B35', $this->reader->string( 'primary', '#000' ) );
	}

	public function test_string_coerces_non_string_to_string(): void {
		$GLOBALS['bs_test_options']['theme_mod_num'] = 42;
		$this->assertSame( '42', $this->reader->string( 'num', 'fallback' ) );
	}

	public function test_bool_truthy_values(): void {
		foreach ( array( true, 1, '1', 'true', 'yes', 'on' ) as $v ) {
			$GLOBALS['bs_test_options']['theme_mod_flag'] = $v;
			$this->assertTrue(
				$this->reader->bool( 'flag', false ),
				'Expected true for: ' . wp_json_encode( $v ),
			);
		}
	}

	public function test_bool_falsy_values(): void {
		foreach ( array( false, 0, '0', '', 'no', 'off', 'false' ) as $v ) {
			$GLOBALS['bs_test_options']['theme_mod_flag'] = $v;
			$this->assertFalse(
				$this->reader->bool( 'flag', true ),
				'Expected false for: ' . wp_json_encode( $v ),
			);
		}
	}

	public function test_int_parses_numeric_string(): void {
		$GLOBALS['bs_test_options']['theme_mod_size'] = '16';
		$this->assertSame( 16, $this->reader->int( 'size', 0 ) );
	}

	public function test_int_returns_default_for_non_numeric(): void {
		$GLOBALS['bs_test_options']['theme_mod_size'] = 'not-a-number';
		$this->assertSame( 10, $this->reader->int( 'size', 10 ) );
	}

	public function test_raw_passes_through_any_value(): void {
		$GLOBALS['bs_test_options']['theme_mod_arr'] = array( 1, 2, 3 );
		$this->assertSame( array( 1, 2, 3 ), $this->reader->raw( 'arr', null ) );
	}
}
