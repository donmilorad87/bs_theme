<?php
/**
 * Tests for CheckboxStylePropsResolver.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Css;

use BlazingSun\Css\CheckboxStylePropsResolver;
use PHPUnit\Framework\TestCase;

final class CheckboxStylePropsResolverTest extends TestCase {

	private CheckboxStylePropsResolver $resolver;

	protected function setUp(): void {
		parent::setUp();
		$this->resolver = new CheckboxStylePropsResolver();
	}

	public function test_all_flags_off_produces_normal_styling(): void {
		$this->assertSame(
			'font-weight:400;font-style:normal;text-transform:none;',
			$this->resolver->resolve( false, false, false ),
		);
	}

	public function test_bold_only(): void {
		$this->assertSame(
			'font-weight:700;font-style:normal;text-transform:none;',
			$this->resolver->resolve( true, false, false ),
		);
	}

	public function test_italic_only(): void {
		$this->assertSame(
			'font-weight:400;font-style:italic;text-transform:none;',
			$this->resolver->resolve( false, true, false ),
		);
	}

	public function test_uppercase_only(): void {
		$this->assertSame(
			'font-weight:400;font-style:normal;text-transform:uppercase;',
			$this->resolver->resolve( false, false, true ),
		);
	}

	public function test_all_flags_on(): void {
		$this->assertSame(
			'font-weight:700;font-style:italic;text-transform:uppercase;',
			$this->resolver->resolve( true, true, true ),
		);
	}
}
