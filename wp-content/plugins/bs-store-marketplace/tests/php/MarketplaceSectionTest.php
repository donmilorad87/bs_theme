<?php
/**
 * Guards the Marketplace menu section the same way BS Store's ScreensTest guards the store's own sections.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Tests;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\StoreMarketplace\Admin\Sections\Marketplace;
use BlazingSun\StoreMarketplace\Controller\ExtensionController;
use BlazingSun\StoreMarketplace\Controller\SellerPagesController;
use BlazingSun\StoreMarketplace\Service\SellerRules;
use PHPUnit\Framework\TestCase;

final class MarketplaceSectionTest extends TestCase {

	public function testScreensFollowTheStoreRules(): void {
		$section = Marketplace::section();
		$this->assertSame( 'dashicons-store', $section['icon'] );
		$this->assertSame( 35, $section['position'] );
		foreach ( $section['screens'] as $screen ) {
			$this->assertMatchesRegularExpression( '/^bs-store-mp-[a-z-]+$/', $screen->slug );
			if ( $screen instanceof CustomScreen ) {
				$this->assertTrue( is_subclass_of( $screen->handler, CustomScreenInterface::class ), $screen->slug );
				continue;
			}
			if ( $screen instanceof SettingsScreen ) {
				foreach ( array_keys( $screen->fields ) as $name ) {
					$this->assertStringStartsWith( 'BS_MP_', $name );
				}
				continue;
			}
			$this->assertInstanceOf( CrudScreen::class, $screen );
			$fields = $screen->model::definition()['fields'];
			foreach ( array_keys( $screen->columns ) as $field ) {
				$this->assertArrayHasKey( $field, $fields, $screen->slug . ': ' . $field );
			}
			foreach ( $screen->fields as $field => $spec ) {
				$this->assertArrayHasKey( $field, $fields, $screen->slug . ': ' . $field );
				$this->assertSame( 'select' === $spec['type'], isset( $spec['options'] ), $screen->slug . ': ' . $field );
			}
		}
	}

	public function testEverySettingHasASeedDefault(): void {
		$seed = implode( "\n", array_map( 'file_get_contents', (array) glob( dirname( __DIR__, 2 ) . '/data/seeds/*.sql' ) ) );
		foreach ( Marketplace::section()['screens'] as $screen ) {
			if ( $screen instanceof SettingsScreen ) {
				foreach ( array_keys( $screen->fields ) as $name ) {
					$this->assertStringContainsString( "'" . $name . "'", $seed );
				}
			}
		}
	}

	public function testTheSectionJoinsTheStoreMenuThroughTheFilter(): void {
		$extension = ( new \ReflectionClass( ExtensionController::class ) )->newInstanceWithoutConstructor();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- BS Store's shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_section_classes'] = array( array( $extension, 'section' ) );
		Screens::reset();
		try {
			$this->assertArrayHasKey( 'marketplace', Screens::sections() );
			$this->assertNotNull( Screens::find( 'bs-store-mp-sellers' ) );
			$this->assertNotNull( Screens::find( 'bs-store-zones' ), 'the store\'s own sections stay' );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_section_classes'] );
			Screens::reset();
		}
	}

	public function testEveryTemplateExistsAndDashboardPathsAreReservedShopAddresses(): void {
		foreach ( ExtensionController::TEMPLATES as $name ) {
			$this->assertFileExists( dirname( __DIR__, 2 ) . '/templates/public/' . $name . '.php' );
		}
		foreach ( array_keys( SellerPagesController::SECTIONS ) as $path ) {
			$parts = explode( '/', $path );
			$last  = end( $parts );
			$this->assertFalse( SellerRules::slug_allowed( $last ), $path );
		}
	}
}
