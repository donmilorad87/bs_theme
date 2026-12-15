<?php
/**
 * Guards the Booking menu section the same way BS Store's ScreensTest guards the store's own sections.
 *
 * @package BlazingSun\StoreBooking
 */

declare(strict_types=1);

namespace BlazingSun\StoreBooking\Tests;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\SettingsScreen;
use BlazingSun\StoreBooking\Admin\Sections\Booking;
use BlazingSun\StoreBooking\Controller\ExtensionController;
use PHPUnit\Framework\TestCase;

final class BookingSectionTest extends TestCase {

	public function testScreensFollowTheStoreRules(): void {
		$section = Booking::section();
		$this->assertSame( 'dashicons-calendar-alt', $section['icon'] );
		$this->assertSame( 25, $section['position'] );
		foreach ( $section['screens'] as $screen ) {
			$this->assertMatchesRegularExpression( '/^bs-store-booking-[a-z-]+$/', $screen->slug );
			if ( $screen instanceof CustomScreen ) {
				$this->assertTrue( is_subclass_of( $screen->handler, CustomScreenInterface::class ), $screen->slug );
				continue;
			}
			if ( $screen instanceof SettingsScreen ) {
				foreach ( array_keys( $screen->fields ) as $name ) {
					$this->assertStringStartsWith( 'BS_BOOKING_', $name );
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

	public function testTheSectionJoinsTheStoreMenuThroughTheFilter(): void {
		$extension = ( new \ReflectionClass( ExtensionController::class ) )->newInstanceWithoutConstructor();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- BS Store's shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_section_classes'] = array( array( $extension, 'section' ) );
		Screens::reset();
		try {
			$this->assertArrayHasKey( 'booking', Screens::sections() );
			$this->assertNotNull( Screens::find( 'bs-store-booking-calendar' ) );
			$this->assertNotNull( Screens::find( 'bs-store-zones' ), 'the store\'s own sections stay' );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_section_classes'] );
			Screens::reset();
		}
	}
}
