<?php
/**
 * MenuClassesSubscriber — appends theme-specific utility classes to the
 * nav menu UL, anchor, submenu UL, and menu-item LI elements.
 *
 * These four filters run on every page render. Keeping them in a tiny
 * dedicated class keeps the diff readable when the theme's utility
 * class vocabulary changes.
 *
 * @package BlazingSun\Theme\Menu
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Menu;

use BlazingSun\Hooks\HookSubscriberInterface;

final class MenuClassesSubscriber implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		return array(
			'nav_menu_args'              => array( 'add_menu_utility_classes', 10, 1 ),
			'nav_menu_link_attributes'   => array( 'add_menu_link_utility_classes', 10, 4 ),
			'nav_menu_submenu_css_class' => array( 'add_submenu_utility_classes', 10, 3 ),
			'nav_menu_css_class'         => array( 'add_menu_item_utility_classes', 10, 4 ),
		);
	}

	public function add_menu_utility_classes( mixed $args ): mixed {
		if ( ! is_array( $args ) ) {
			return $args;
		}
		$menu_class         = isset( $args['menu_class'] ) ? (string) $args['menu_class'] : '';
		$parts              = array_filter( preg_split( '/\s+/', trim( $menu_class ) ) );
		$parts[]            = 'bs-m0';
		$parts[]            = 'bs-p0';
		$args['menu_class'] = trim( implode( ' ', array_values( array_unique( $parts ) ) ) );
		return $args;
	}

	public function add_menu_link_utility_classes( mixed $atts, mixed $item, mixed $args, mixed $depth ): mixed {
		if ( ! is_object( $args ) || ! property_exists( $args, 'menu_id' ) || 'primary-menu' !== $args->menu_id ) {
			return $atts;
		}
		if ( ! is_array( $atts ) ) {
			return $atts;
		}
		$class_str     = isset( $atts['class'] ) ? (string) $atts['class'] : '';
		$classes       = array_filter( preg_split( '/\s+/', trim( $class_str ) ) );
		$classes[]     = 0 === (int) $depth ? 'bs-dib' : 'bs-db';
		$atts['class'] = trim( implode( ' ', array_values( array_unique( $classes ) ) ) );
		return $atts;
	}

	public function add_submenu_utility_classes( mixed $classes, mixed $args, mixed $depth ): mixed {
		if ( ! is_array( $classes ) ) {
			return $classes;
		}
		$classes[] = 'bs-m0';
		$classes[] = 'bs-p0';
		return array_values( array_unique( $classes ) );
	}

	public function add_menu_item_utility_classes( mixed $classes, mixed $item, mixed $args, mixed $depth ): mixed {
		if ( ! is_array( $classes ) ) {
			return $classes;
		}
		if ( isset( $args->container_class ) && 'widget-menu' === $args->container_class ) {
			$classes[] = 'bs-mb4';
		}
		return array_values( array_unique( $classes ) );
	}
}
