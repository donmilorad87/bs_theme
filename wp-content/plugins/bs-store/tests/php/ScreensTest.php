<?php
/**
 * Guards the screen definitions: every column and form field of a list screen must be a column of its model.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Tests;

use BlazingSun\Store\Admin\CrudScreen;
use BlazingSun\Store\Admin\CustomScreen;
use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Screens;
use BlazingSun\Store\Admin\SettingsScreen;
use PHPUnit\Framework\TestCase;

final class ScreensTest extends TestCase {

	public function testScreensOnlyUseColumnsTheirModelHas(): void {
		$slugs = array();
		foreach ( Screens::all() as $screen ) {
			$this->assertNotContains( $screen->slug, $slugs, 'slug used twice' );
			$slugs[] = $screen->slug;
			$this->assertMatchesRegularExpression( '/^bs-store-[a-z-]+$/', $screen->slug );
			if ( $screen instanceof CustomScreen ) {
				$this->assertTrue( is_subclass_of( $screen->handler, CustomScreenInterface::class ), $screen->slug );
			}
			if ( ! $screen instanceof CrudScreen ) {
				continue;
			}
			$fields = $screen->model::definition()['fields'];
			foreach ( array_keys( $screen->columns ) as $field ) {
				$this->assertArrayHasKey( $field, $fields, $screen->slug . ': ' . $field );
			}
			foreach ( $screen->fields as $field => $spec ) {
				$this->assertContains( $spec['type'], array( 'text', 'number', 'switch', 'select', 'textarea', 'html', 'date', 'datetime', 'media', 'multiselect', 'color' ), $screen->slug . ': ' . $field );
				// Display keys: units next to the input, a card heading, a required mark, a coloured label in the list.
				foreach ( array( 'prefix', 'suffix', 'section' ) as $key ) {
					if ( isset( $spec[ $key ] ) ) {
						$this->assertTrue( is_string( $spec[ $key ] ) || ( 'section' !== $key && $spec[ $key ] instanceof \Closure ), $screen->slug . ': ' . $field . ' ' . $key );
					}
				}
				if ( isset( $spec['required'] ) ) {
					$this->assertIsBool( $spec['required'], $screen->slug . ': ' . $field );
				}
				if ( isset( $spec['badge'] ) ) {
					$this->assertArrayHasKey( $spec['badge'], $fields, $screen->slug . ': ' . $field . ' badge colour column' );
				}
				$this->assertSame( in_array( $spec['type'], array( 'select', 'multiselect' ), true ), isset( $spec['options'] ), $screen->slug . ': ' . $field );
				// A multiselect is stored in a link table (table, own column, link column), every other field in a column of the model.
				if ( 'multiselect' === $spec['type'] ) {
					$this->assertCount( 3, $spec['association'], $screen->slug . ': ' . $field );
				} else {
					$this->assertArrayHasKey( $field, $fields, $screen->slug . ': ' . $field );
				}
			}
			if ( '' !== $screen->parent_field ) {
				$this->assertArrayHasKey( $screen->parent_field, $fields );
			}
			if ( null !== $screen->kpis ) {
				$this->assertInstanceOf( \Closure::class, $screen->kpis, $screen->slug );
			}
		}
		$this->assertNotNull( Screens::find( 'bs-store-zones' ) );
		$this->assertNull( Screens::find( 'bs-store-nope' ) );
	}

	public function testStatusListsShowColouredLabelsAndPickColours(): void {
		foreach ( array( 'bs-store-statuses', 'bs-store-return-statuses' ) as $slug ) {
			$screen = Screens::find( $slug );
			$this->assertInstanceOf( CrudScreen::class, $screen );
			$this->assertSame( 'color', $screen->fields['name']['badge'], $slug );
			$this->assertSame( 'color', $screen->fields['color']['type'], $slug );
			$this->assertArrayNotHasKey( 'color', $screen->columns, $slug . ': the label shows the colour' );
		}
	}

	public function testSettingsScreensUseWellFormedDisplayKeys(): void {
		foreach ( Screens::all() as $screen ) {
			if ( ! $screen instanceof SettingsScreen ) {
				continue;
			}
			foreach ( $screen->fields as $field => $spec ) {
				$this->assertContains( $spec['type'], array( 'text', 'number', 'switch', 'select', 'textarea', 'html', 'date', 'datetime', 'media', 'multiselect', 'color' ), $screen->slug . ': ' . $field );
				foreach ( array( 'prefix', 'suffix' ) as $key ) {
					if ( isset( $spec[ $key ] ) ) {
						$this->assertTrue( is_string( $spec[ $key ] ) || $spec[ $key ] instanceof \Closure, $screen->slug . ': ' . $field . ' ' . $key );
					}
				}
				if ( isset( $spec['section'] ) ) {
					$this->assertIsString( $spec['section'], $screen->slug . ': ' . $field );
				}
			}
		}

		$orders = Screens::find( 'bs-store-order-preferences' );
		$this->assertInstanceOf( SettingsScreen::class, $orders );
		$this->assertSame( 'General', $orders->fields[ array_key_first( $orders->fields ) ]['section'], 'the first field opens the first card' );
		$this->assertSame( 'Gift options', $orders->fields['BS_GIFT_WRAPPING']['section'] );
		$this->assertInstanceOf( \Closure::class, $orders->fields['BS_GIFT_WRAPPING_PRICE']['prefix'], 'currency sign read when the form is shown' );
		$this->assertSame( 'tax excl.', $orders->fields['BS_PURCHASE_MINIMUM']['suffix'] );
	}

	public function testCustomersListHasKeyFigures(): void {
		$screen = Screens::find( 'bs-store-customers' );
		$this->assertInstanceOf( CrudScreen::class, $screen );
		$this->assertInstanceOf( \Closure::class, $screen->kpis );
	}

	public function testExtensionsAddSectionsThroughTheFilter(): void {
		// A section as an extension plugin declares it.
		$section = new class() {
			/**
			 * Section definition.
			 *
			 * @return array{title:string,icon:string,position:int,screens:array<int,mixed>}
			 */
			public static function section(): array {
				return array(
					'title'    => 'Booking',
					'icon'     => 'dashicons-calendar-alt',
					'position' => 999,
					'screens'  => array(),
				);
			}
		};
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- the shared test filter registry.
		$GLOBALS['bs_test_filters']['bs_store_section_classes'] = array(
			static fn( array $classes ): array => $classes + array(
				'booking' => $section::class,
				'broken'  => \stdClass::class,
			),
		);
		Screens::reset();
		try {
			$sections = Screens::sections();
			$this->assertSame( 'Booking', $sections['booking']['title'] );
			$this->assertArrayNotHasKey( 'broken', $sections );
			$this->assertArrayHasKey( 'catalog', $sections );
			$this->assertSame( 'booking', array_keys( $sections )[ count( $sections ) - 1 ], 'sorted by position' );
		} finally {
			unset( $GLOBALS['bs_test_filters']['bs_store_section_classes'] );
			Screens::reset();
		}
	}
}
