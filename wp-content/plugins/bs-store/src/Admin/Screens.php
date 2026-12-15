<?php
/**
 * Every admin screen of the store, grouped into the menu sections.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

use BlazingSun\Store\Model\ObjectModel;

/**
 * A section is a class in Admin\Sections with a static section() method; it is found by its file, nothing is registered.
 * A new screen is one entry in its section (plus its model and table); the controller, list and form are shared.
 */
final class Screens {

	/**
	 * Sections, loaded once per request.
	 *
	 * @var array<string,array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}>|null
	 */
	private static ?array $sections = null;

	/**
	 * Menu sections in menu order.
	 *
	 * @return array<string,array{title:string,icon:string,position:int,screens:array<int,CrudScreen|SettingsScreen|CustomScreen>}>
	 */
	public static function sections(): array {
		if ( null === self::$sections ) {
			$files   = glob( __DIR__ . '/Sections/*.php' );
			$classes = array();
			foreach ( false === $files ? array() : $files as $file ) {
				$name                           = basename( $file, '.php' );
				$classes[ strtolower( $name ) ] = __NAMESPACE__ . '\\Sections\\' . $name;
			}
			/**
			 * Store extensions (BS Booking, BS Marketplace) add their menu sections here: slug => class with a static
			 * section() method. They then live inside the BS Store panel, with no admin panel of their own.
			 *
			 * @param array<string,string> $classes Section classes by slug.
			 */
			$classes        = (array) apply_filters( 'bs_store_section_classes', $classes );
			self::$sections = array();
			foreach ( $classes as $slug => $class ) {
				if ( ! is_string( $class ) || ! method_exists( $class, 'section' ) ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a broken extension must leave a trace.
					error_log( '[bs-store] Menu section ' . sanitize_key( (string) $slug ) . ' has no section() method; left out.' );
					continue;
				}
				self::$sections[ sanitize_key( (string) $slug ) ] = $class::section();
			}
			uasort( self::$sections, static fn( array $a, array $b ): int => $a['position'] <=> $b['position'] );
		}

		return self::$sections;
	}

	/**
	 * Every screen.
	 *
	 * @return array<int,CrudScreen|SettingsScreen|CustomScreen>
	 */
	public static function all(): array {
		return array_merge( ...array_values( array_column( self::sections(), 'screens' ) ) );
	}

	/**
	 * Screen with the given page slug.
	 *
	 * @param string $slug Page slug.
	 */
	public static function find( string $slug ): CrudScreen|SettingsScreen|CustomScreen|null {
		foreach ( self::all() as $screen ) {
			if ( $screen->slug === $slug ) {
				return $screen;
			}
		}

		return null;
	}

	/**
	 * Choices of a select or multiselect field.
	 *
	 * @param array<string,mixed> $spec Field spec.
	 * @return array<int|string,string> Value => label.
	 */
	public static function options( array $spec ): array {
		$options = $spec['options'] ?? array();
		// A closure is called only when the field is shown (WordPress users, carriers by reference), not on every admin request.
		if ( $options instanceof \Closure ) {
			$options = $options();
		}
		if ( isset( $options[0] ) && is_string( $options[0] ) && is_subclass_of( $options[0], ObjectModel::class ) ) {
			$options = $options[0]::options( $options[1] );
		}

		return isset( $spec['empty'] ) ? array( 0 => $spec['empty'] ) + $options : $options;
	}

	/**
	 * Forgets the loaded sections (tests, or after an extension is switched on in the same request).
	 */
	public static function reset(): void {
		self::$sections = null;
	}
}
