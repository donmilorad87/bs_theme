<?php
/**
 * Tests for HreflangUrlSanitizer.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Seo;

use BlazingSun\Seo\Hreflang\HreflangUrlSanitizer;
use PHPUnit\Framework\TestCase;

final class HreflangUrlSanitizerTest extends TestCase {

	private HreflangUrlSanitizer $sanitizer;

	protected function setUp(): void {
		parent::setUp();
		$this->sanitizer = new HreflangUrlSanitizer();
	}

	public function test_absolute_url_passes_through(): void {
		$this->assertSame( 'https://example.com/foo', $this->sanitizer->sanitize( 'https://example.com/foo' ) );
	}

	public function test_root_relative_path_is_kept(): void {
		$this->assertSame( '/about', $this->sanitizer->sanitize( '/about' ) );
	}

	public function test_empty_string_returns_empty(): void {
		$this->assertSame( '', $this->sanitizer->sanitize( '' ) );
	}

	public function test_whitespace_only_returns_empty(): void {
		$this->assertSame( '', $this->sanitizer->sanitize( '   ' ) );
	}

	public function test_non_string_returns_empty(): void {
		$this->assertSame( '', $this->sanitizer->sanitize( null ) );
		$this->assertSame( '', $this->sanitizer->sanitize( array( 'x' ) ) );
		$this->assertSame( '', $this->sanitizer->sanitize( 42 ) );
	}

	public function test_trims_surrounding_whitespace(): void {
		$this->assertSame( '/home', $this->sanitizer->sanitize( '  /home  ' ) );
	}
}
