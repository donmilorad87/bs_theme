<?php
/**
 * Tests for ThemePalette: Customizer colours offered as the theme.json palette.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Css;

use BlazingSun\Css\ColorVariableMap;
use BlazingSun\Css\ThemeModReader;
use BlazingSun\Css\ThemePalette;
use PHPUnit\Framework\TestCase;

final class ThemePaletteTest extends TestCase {

	private ThemePalette $palette;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['bs_test_options'] = array();
		$this->palette              = new ThemePalette( new ColorVariableMap(), new ThemeModReader() );
	}

	public function test_colors_use_the_customizer_defaults(): void {
		$colors = array_column( $this->palette->colors(), 'color', 'slug' );

		$this->assertSame( '#FF6B35', $colors['bs-accent'] );
		$this->assertSame( '#333333', $colors['bs-footer'] );
	}

	public function test_colors_follow_a_saved_customizer_value(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_topbar_bg_color'] = '#123456';

		$colors = array_column( $this->palette->colors(), 'color', 'slug' );

		$this->assertSame( '#123456', $colors['bs-accent'] );
	}

	public function test_an_invalid_saved_value_falls_back_to_the_default(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_topbar_bg_color'] = 'red;}body{display:none';

		$colors = array_column( $this->palette->colors(), 'color', 'slug' );

		$this->assertSame( '#FF6B35', $colors['bs-accent'] );
	}

	public function test_every_color_has_a_name_and_points_at_a_known_variable(): void {
		$variables = ( new ColorVariableMap() )->entries();

		foreach ( $this->palette->entries() as $slug => $entry ) {
			$this->assertStringStartsWith( 'bs-', $slug );
			$this->assertNotSame( '', $entry[0] );
			$this->assertArrayHasKey( $entry[1], $variables, $slug );
		}
	}

	public function test_css_ties_each_preset_to_its_theme_variable(): void {
		$this->assertStringContainsString( '--wp--preset--color--bs-accent:var(--bs-topbar-bg-color);', $this->palette->render() );
	}
}
