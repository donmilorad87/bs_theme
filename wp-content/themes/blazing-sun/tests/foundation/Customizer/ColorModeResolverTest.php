<?php
/**
 * Tests for ColorModeResolver.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Customizer;

use BlazingSun\Customizer\Support\ColorModeResolver;
use PHPUnit\Framework\TestCase;

final class ColorModeResolverTest extends TestCase {

	private ColorModeResolver $resolver;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_options'] = array();
		$this->resolver             = new ColorModeResolver();
	}

	public function test_returns_both_when_toggle_enabled(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_toggle_enabled'] = true;
		$this->assertSame( 'both', $this->resolver->mode() );
		$this->assertTrue( $this->resolver->should_show_light() );
		$this->assertTrue( $this->resolver->should_show_dark() );
	}

	public function test_light_mode_hides_dark_colors(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_toggle_enabled'] = false;
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_color_mode']     = 'light';
		$this->assertSame( 'light', $this->resolver->mode() );
		$this->assertTrue( $this->resolver->should_show_light() );
		$this->assertFalse( $this->resolver->should_show_dark() );
	}

	public function test_dark_mode_hides_light_colors(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_toggle_enabled'] = false;
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_color_mode']     = 'dark';
		$this->assertSame( 'dark', $this->resolver->mode() );
		$this->assertFalse( $this->resolver->should_show_light() );
		$this->assertTrue( $this->resolver->should_show_dark() );
	}

	public function test_defaults_to_both_when_toggle_defaults_on(): void {
		/* bs_theme_toggle_enabled has default `true` → mode=both */
		$this->assertSame( 'both', $this->resolver->mode() );
	}

	public function test_unknown_mode_falls_back_to_light(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_toggle_enabled'] = false;
		$GLOBALS['bs_test_options']['theme_mod_bs_theme_color_mode']     = 'garbage';
		$this->assertSame( 'light', $this->resolver->mode() );
	}
}
