<?php
/**
 * Tests for AjaxRequestParser.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Seo;

use BlazingSun\Seo\Admin\AjaxRequestParser;
use PHPUnit\Framework\TestCase;

final class AjaxRequestParserTest extends TestCase {

	private AjaxRequestParser $parser;

	protected function setUp(): void {
		parent::setUp();
		$_POST        = array();
		$this->parser = new AjaxRequestParser();
	}

	public function test_parse_input_returns_empty_when_no_payload(): void {
		$this->assertSame( array(), $this->parser->parse_input() );
	}

	public function test_parse_input_decodes_json_payload(): void {
		$_POST['input'] = wp_json_encode( array( 'title' => 'My Site' ) );
		$this->assertSame( array( 'title' => 'My Site' ), $this->parser->parse_input() );
	}

	public function test_parse_input_returns_empty_for_non_array_json(): void {
		$_POST['input'] = '"plain string"';
		$this->assertSame( array(), $this->parser->parse_input() );
	}

	public function test_parse_input_returns_empty_for_garbage(): void {
		$_POST['input'] = 'not json';
		$this->assertSame( array(), $this->parser->parse_input() );
	}

	public function test_string_returns_sanitized_value(): void {
		$this->assertSame( 'Hello', $this->parser->string( array( 'k' => 'Hello' ), 'k' ) );
	}

	public function test_string_returns_empty_for_missing_key(): void {
		$this->assertSame( '', $this->parser->string( array(), 'absent' ) );
	}

	public function test_string_coerces_non_string_value(): void {
		$this->assertSame( '42', $this->parser->string( array( 'n' => 42 ), 'n' ) );
	}

	public function test_string_truncates_overlong_input(): void {
		$huge = str_repeat( 'a', 6000 );
		$this->assertSame( 5000, mb_strlen( $this->parser->string( array( 'big' => $huge ), 'big' ) ) );
	}
}
