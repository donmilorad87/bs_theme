<?php
/**
 * Guards the Preferences settings against their seed file: every seeded default belongs to a field.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\Pages\CustomCodePage;
use BlazingSun\Store\Admin\Pages\ThemesPage;
use BlazingSun\Store\Admin\Sections\Preferences;
use BlazingSun\Store\Admin\SettingsScreen;
use PHPUnit\Framework\TestCase;

final class PreferencesTest extends TestCase {

	public function testSeededDefaultsBelongToASettingsField(): void {
		$names = array();
		foreach ( Preferences::section()['screens'] as $screen ) {
			if ( $screen instanceof SettingsScreen ) {
				$names = array_merge( $names, array_keys( $screen->fields ) );
			}
		}
		foreach ( $names as $name ) {
			$this->assertMatchesRegularExpression( '/^BS_[A-Za-z0-9_]+$/', $name );
		}

		// Settings kept by the Themes and Custom Code pages (their own forms).
		$names = array_merge( $names, ThemesPage::SETTINGS, CustomCodePage::SETTINGS );

		$sql = '';
		foreach ( array( '070_preferences.sql', '071_preferences_parity.sql' ) as $file ) {
			$sql .= (string) file_get_contents( dirname( __DIR__, 2 ) . '/data/seeds/' . $file );
		}
		preg_match_all( "/VALUES \\('([A-Za-z0-9_]+)'/", $sql, $m );
		$this->assertNotEmpty( $m[1] );
		$this->assertSame( array(), array_diff( $m[1], $names ), 'seeded settings without a field' );
		$this->assertSame( $m[1], array_unique( $m[1] ), 'setting seeded twice' );
		foreach ( array( 'BS_DISPLAY_PDF_INLINE', 'BS_MAIL_EMAIL_MESSAGE', 'BS_CUSTOMER_FULL_FIRSTNAME', 'BS_CANONICAL_REDIRECT', 'BS_EMIT_SEO_FIELDS', 'BS_STORES_DISPLAY_FOOTER', 'BS_DEFAULT_WAREHOUSE_NEW_PRODUCT', 'BS_FORCE_FRIENDLY_PRODUCT' ) as $added ) {
			$this->assertContains( $added, $m[1], $added . ' has a default' );
		}
	}

	public function testRouteFieldsRefuseInvalidPatterns(): void {
		$seo = null;
		foreach ( Preferences::section()['screens'] as $screen ) {
			if ( 'bs-store-seo-urls' === $screen->slug ) {
				$seo = $screen;
			}
		}
		$this->assertInstanceOf( SettingsScreen::class, $seo );
		$this->assertTrue( $seo->fields['BS_ROUTE_product_rule']['check']( '{categories:/}{rewrite}' ) );
		$this->assertFalse( $seo->fields['BS_ROUTE_product_rule']['check']( '{categories:/}' ) );
		$this->assertFalse( $seo->fields['BS_STORE_BASE_SLUG']['check']( 'my shop' ) );
	}
}
