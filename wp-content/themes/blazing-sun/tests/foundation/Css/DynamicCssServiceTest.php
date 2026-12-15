<?php
/**
 * Integration tests for DynamicCssService.
 *
 * Resolves the fully-composed service from the real container, verifies
 * the output contains the expected landmark selectors from every section,
 * and exercises the cache round-trip.
 *
 * @package BlazingSun\Tests\Foundation
 */

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Css;

use BlazingSun\Container\ContainerFactory;
use BlazingSun\Css\DynamicCssService;
use PHPUnit\Framework\TestCase;

final class DynamicCssServiceTest extends TestCase {

	private DynamicCssService $service;

	protected function setUp(): void {
		parent::setUp();
		ContainerFactory::reset();
		$GLOBALS['bs_test_options']       = array();
		$GLOBALS['bs_test_transients']    = array();
		$GLOBALS['bs_test_transient_ttl'] = array();
		$this->service                    = ContainerFactory::build()->get( DynamicCssService::class );
	}

	protected function tearDown(): void {
		ContainerFactory::reset();
		parent::tearDown();
	}

	public function test_build_returns_non_empty_string_with_default_theme_mods(): void {
		$css = $this->service->build();
		$this->assertNotSame( '', $css );
	}

	public function test_build_contains_landmarks_from_every_section(): void {
		$css = $this->service->build();

		/* Variables */
		$this->assertStringContainsString( '--bs-topbar-bg-color', $css );
		$this->assertStringContainsString( '[data-theme="dark"]', $css );
		/* Container + layout */
		$this->assertStringContainsString( '.bs-tb-c,', $css );
		$this->assertStringContainsString( '.bs-ly.bs-c', $css );
		/* Topbar / header / menu */
		$this->assertStringContainsString( '.bs-tb {', $css );
		$this->assertStringContainsString( '.bs-hd {', $css );
		$this->assertStringContainsString( '.bs-nav .menu > li > a', $css );
		/* Mobile menu */
		$this->assertStringContainsString( '@media screen and (max-width: 768px)', $css );
		/* Breadcrumb / typography / form / social */
		$this->assertStringContainsString( '.bs-bc a', $css );
		$this->assertStringContainsString( 'h1, .entry-title, .page-title', $css );
		$this->assertStringContainsString( '.bs-cf input[type=\'text\']', $css );
		$this->assertStringContainsString( '.bs-si a', $css );
		/* Footer / back-to-top / auth */
		$this->assertStringContainsString( '.site-footer', $css );
		$this->assertStringContainsString( '.bs-btt', $css );
		$this->assertStringContainsString( '.bs-al-lk', $css );
	}

	public function test_font_section_is_empty_when_fonts_disabled(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_font_enabled'] = false;
		$css = $this->service->build();
		$this->assertStringNotContainsString( '@font-face', $css );
	}

	public function test_render_memoises_via_cache(): void {
		$first = $this->service->render();
		$GLOBALS['bs_test_options']['theme_mod_bs_container_max_width'] = 1400;
		$second = $this->service->render();
		$this->assertSame( $first, $second, 'Second render should come from cache' );
	}

	public function test_invalidate_forces_fresh_build(): void {
		$first = $this->service->render();
		$this->service->invalidate();
		$GLOBALS['bs_test_options']['theme_mod_bs_container_max_width'] = 1400;
		$second = $this->service->render();
		$this->assertNotSame( $first, $second );
		$this->assertStringContainsString( 'max-width:1400px', $second );
	}

	public function test_custom_container_max_width_reflected_in_output(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_container_max_width'] = 1600;
		$css = $this->service->build();
		$this->assertStringContainsString( 'max-width:1600px', $css );
	}

	public function test_back_to_top_disabled_emits_hide_rule(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_back_to_top_enabled'] = false;
		$css = $this->service->build();
		$this->assertStringContainsString( '.bs-btt { display:none !important; }', $css );
	}
}
