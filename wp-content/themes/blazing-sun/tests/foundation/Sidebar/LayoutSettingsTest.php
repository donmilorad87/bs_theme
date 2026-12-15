<?php

declare(strict_types=1);

namespace BlazingSun\Tests\Foundation\Sidebar;

use BlazingSun\Sidebar\LayoutSettings;
use BlazingSun\Sidebar\SidebarMeta;
use PHPUnit\Framework\TestCase;

final class LayoutSettingsTest extends TestCase {

	protected function tearDown(): void {
		foreach ( array_keys( $GLOBALS['bs_test_options'] ?? array() ) as $key ) {
			if ( str_starts_with( (string) $key, 'theme_mod_bs_sidebar_' ) ) {
				unset( $GLOBALS['bs_test_options'][ $key ] );
			}
		}
	}

	public function test_defaults_keep_the_site_as_it_was(): void {
		$this->assertSame(
			array(
				'enabled' => true,
				'types'   => array( 'post', 'archive' ),
				'width'   => 280,
			),
			LayoutSettings::side( 'right' )
		);
		$this->assertSame( array( 'shop' ), LayoutSettings::side( 'left' )['types'] );
		$this->assertFalse( LayoutSettings::sticky() );
	}

	public function test_saved_settings_are_read_and_width_is_clamped(): void {
		$GLOBALS['bs_test_options']['theme_mod_bs_sidebar_left_enabled'] = false;
		$GLOBALS['bs_test_options']['theme_mod_bs_sidebar_left_on_page'] = true;
		$GLOBALS['bs_test_options']['theme_mod_bs_sidebar_left_on_shop'] = false;
		$GLOBALS['bs_test_options']['theme_mod_bs_sidebar_left_width']   = '999';

		$this->assertSame(
			array(
				'enabled' => false,
				'types'   => array( 'page' ),
				'width'   => 360,
			),
			LayoutSettings::side( 'left' )
		);
	}

	public function test_page_meta_accepts_only_known_values(): void {
		$this->assertSame( 'show', SidebarMeta::sanitize( 'bs_layout_left', 'show' ) );
		$this->assertSame( '', SidebarMeta::sanitize( 'bs_layout_left', 'on' ) );
		$this->assertSame( 'page', SidebarMeta::sanitize( 'bs_layout_right_content', 'page' ) );
		$this->assertSame( '', SidebarMeta::sanitize( 'bs_layout_full_width', array( 'on' ) ) );
		$this->assertSame( '', SidebarMeta::sanitize( 'bs_unknown', 'on' ) );
	}
}
