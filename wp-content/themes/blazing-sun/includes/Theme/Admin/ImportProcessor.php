<?php
/**
 * ImportProcessor — applies the five sections of an export bundle
 * (theme_mods, options, widgets, nav_menus, block_content) back onto
 * the site.
 *
 * Every write is gated on whitelists so an untrusted import file can't
 * set arbitrary options or theme_mods.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class ImportProcessor {

	private const MAX_MODS          = 300;
	private const MAX_OPTS          = 20;
	private const MAX_WIDGET_TYPES  = 20;
	private const MAX_WIDGET_IDS    = 50;
	private const MAX_SIDEBAR_LINES = 260;
	private const MAX_MENUS         = 20;
	private const MAX_MENU_ITEMS    = 200;
	private const MAX_LOCATIONS     = 20;
	private const MAX_PAGES         = 100;

	private const ALLOWED_THEME_MOD_PREFIXES = array( 'BS_', 'custom_logo', 'nav_menu_locations' );

	private const ALLOWED_OPTIONS = array(
		'bs_contact_point',
		'bs_social_networks',
		'bs_social_icons_enabled',
		'bs_contact_pointers',
		'bs_email_config',
		'bs_email_template_enabled',
		'bs_jwt_auth',
		'blogname',
		'blogdescription',
		'site_icon',
	);

	private const ALLOWED_WIDGET_TYPES = array(
		'bs_company_info',
		'bs_contact_point',
		'bs_social_icons',
		'bs_menu',
		'block',
	);

	/**
	 * @param array<string, mixed> $data
	 */
	public function theme_mods( array $data ): void {
		if ( ! is_array( $data['theme_mods'] ?? null ) ) {
			return;
		}
		$count = 0;
		foreach ( $data['theme_mods'] as $key => $value ) {
			if ( $count >= self::MAX_MODS ) {
				break;
			}
			++$count;
			if ( ! $this->is_allowed_theme_mod( (string) $key ) ) {
				continue;
			}
			set_theme_mod( sanitize_text_field( (string) $key ), $value );
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function options( array $data ): void {
		if ( ! is_array( $data['options'] ?? null ) ) {
			return;
		}
		$count = 0;
		foreach ( $data['options'] as $key => $value ) {
			if ( $count >= self::MAX_OPTS ) {
				break;
			}
			++$count;
			if ( in_array( $key, self::ALLOWED_OPTIONS, true ) ) {
				update_option( sanitize_text_field( (string) $key ), $value );
			}
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function widgets( array $data ): void {
		$widgets = is_array( $data['widgets'] ?? null ) ? $data['widgets'] : null;
		if ( null === $widgets ) {
			return;
		}
		if ( is_array( $widgets['instances'] ?? null ) ) {
			$this->import_widget_instances( $widgets['instances'] );
		}
		if ( is_array( $widgets['sidebars'] ?? null ) ) {
			$this->import_widget_sidebars( $widgets['sidebars'] );
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function nav_menus( array $data ): void {
		$nav = is_array( $data['nav_menus'] ?? null ) ? $data['nav_menus'] : null;
		if ( null === $nav ) {
			return;
		}
		$slug_to_term_id = is_array( $nav['menus'] ?? null ) ? $this->import_menu_terms( $nav['menus'] ) : array();
		if ( is_array( $nav['locations'] ?? null ) ) {
			$this->import_locations( $nav['locations'], $slug_to_term_id );
		}
	}

	/**
	 * Swap the `_bs_menu_slug` marker on menu-widget instances back to a
	 * real `nav_menu` term ID (for targets in the newly-imported site).
	 */
	public function fixup_menu_widget_term_ids(): void {
		$widget_data = get_option( 'widget_bs_menu', array() );
		if ( ! is_array( $widget_data ) ) {
			return;
		}

		$changed = false;
		$count   = 0;
		foreach ( $widget_data as $key => $instance ) {
			if ( $count >= 50 ) {
				break;
			}
			++$count;
			if ( ! is_array( $instance ) || ! isset( $instance['_bs_menu_slug'] ) ) {
				continue;
			}
			$slug     = sanitize_title( (string) $instance['_bs_menu_slug'] );
			$menu_obj = wp_get_nav_menu_object( $slug );
			if ( $menu_obj && ! is_wp_error( $menu_obj ) ) {
				$widget_data[ $key ]['nav_menu'] = $menu_obj->term_id;
				$changed                         = true;
			}
			unset( $widget_data[ $key ]['_bs_menu_slug'] );
		}
		if ( $changed ) {
			update_option( 'widget_bs_menu', $widget_data );
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function block_content( array $data ): void {
		if ( ! is_array( $data['block_content'] ?? null ) ) {
			return;
		}
		$count = 0;
		foreach ( $data['block_content'] as $page_data ) {
			if ( $count >= self::MAX_PAGES ) {
				break;
			}
			++$count;
			if ( is_array( $page_data ) ) {
				$this->import_block_page( $page_data );
			}
		}
	}

	private function is_allowed_theme_mod( string $key ): bool {
		foreach ( self::ALLOWED_THEME_MOD_PREFIXES as $prefix ) {
			if ( 0 === strpos( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string, mixed> $instances
	 */
	private function import_widget_instances( array $instances ): void {
		$count = 0;
		foreach ( $instances as $type => $data ) {
			if ( $count >= self::MAX_WIDGET_TYPES ) {
				break;
			}
			++$count;
			if ( ! in_array( $type, self::ALLOWED_WIDGET_TYPES, true ) || ! is_array( $data ) ) {
				continue;
			}
			update_option( 'widget_' . sanitize_text_field( (string) $type ), $data );
		}
	}

	/**
	 * @param array<string, mixed> $sidebars
	 */
	private function import_widget_sidebars( array $sidebars ): void {
		$allowed = $this->allowed_sidebar_ids();
		$current = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}

		$count = 0;
		foreach ( $sidebars as $sidebar_id => $widget_ids ) {
			if ( $count >= self::MAX_SIDEBAR_LINES ) {
				break;
			}
			++$count;
			if ( ! in_array( $sidebar_id, $allowed, true ) || ! is_array( $widget_ids ) ) {
				continue;
			}
			$current[ $sidebar_id ] = $this->sanitize_widget_id_list( $widget_ids );
		}
		update_option( 'sidebars_widgets', $current );
	}

	/**
	 * @return array<int, string>
	 */
	private function allowed_sidebar_ids(): array {
		$ids = array(
			'top-bar',
			'footer-column-1',
			'footer-column-2',
			'footer-column-3',
			'footer-column-4',
			'footer-column-5',
			'before-footer',
			'after-footer',
			'wp_inactive_widgets',
		);
		if ( function_exists( 'bs_get_language_manager' ) ) {
			$l_count = 0;
			foreach ( bs_get_language_manager()->get_enabled() as $lang ) {
				if ( $l_count >= 50 ) {
					break;
				}
				++$l_count;
				for ( $col = 1; $col <= 5; $col++ ) {
					$ids[] = 'footer-column-' . $col . '-' . $lang['iso2'];
				}
				$ids[] = 'top-bar-' . $lang['iso2'];
				$ids[] = 'before-footer-' . $lang['iso2'];
				$ids[] = 'after-footer-' . $lang['iso2'];
			}
		}
		return $ids;
	}

	/**
	 * @param array<int, mixed> $ids
	 * @return array<int, string>
	 */
	private function sanitize_widget_id_list( array $ids ): array {
		$clean = array();
		$count = 0;
		foreach ( $ids as $id ) {
			if ( $count >= self::MAX_WIDGET_IDS ) {
				break;
			}
			++$count;
			if ( is_string( $id ) && preg_match( '/^[a-z_]+-\d+$/i', $id ) ) {
				$clean[] = $id;
			}
		}
		return $clean;
	}

	/**
	 * @param array<int, mixed> $menus
	 * @return array<string, int>
	 */
	private function import_menu_terms( array $menus ): array {
		$map   = array();
		$count = 0;
		foreach ( $menus as $menu_data ) {
			if ( $count >= self::MAX_MENUS ) {
				break;
			}
			++$count;
			if ( ! is_array( $menu_data ) ) {
				continue;
			}
			$name = isset( $menu_data['name'] ) ? sanitize_text_field( (string) $menu_data['name'] ) : '';
			$slug = isset( $menu_data['slug'] ) ? sanitize_title( (string) $menu_data['slug'] ) : '';
			if ( '' === $name || '' === $slug ) {
				continue;
			}

			$existing = wp_get_nav_menu_object( $slug );
			if ( $existing && ! is_wp_error( $existing ) ) {
				$term_id = (int) $existing->term_id;
				$this->delete_menu_items( $term_id );
			} else {
				$result = wp_create_nav_menu( $name );
				if ( is_wp_error( $result ) ) {
					continue;
				}
				$term_id = (int) $result;
			}

			$map[ $slug ] = $term_id;
			$items        = is_array( $menu_data['items'] ?? null ) ? $menu_data['items'] : array();
			$this->import_menu_items( $term_id, $items );
		}
		return $map;
	}

	private function delete_menu_items( int $menu_term_id ): void {
		$existing = wp_get_nav_menu_items( $menu_term_id );
		if ( ! is_array( $existing ) ) {
			return;
		}
		$count = 0;
		foreach ( $existing as $item ) {
			if ( $count >= self::MAX_MENU_ITEMS ) {
				break;
			}
			++$count;
			wp_delete_post( (int) $item->ID, true );
		}
	}

	/**
	 * @param array<int, mixed> $items
	 */
	private function import_menu_items( int $menu_term_id, array $items ): void {
		$index_to_post_id = array();
		$count            = 0;
		foreach ( $items as $idx => $item_data ) {
			if ( $count >= self::MAX_MENU_ITEMS ) {
				break;
			}
			++$count;
			if ( ! is_array( $item_data ) ) {
				continue;
			}
			$parent_index = isset( $item_data['parent_index'] ) ? (int) $item_data['parent_index'] : -1;
			$parent_id    = $parent_index >= 0 && isset( $index_to_post_id[ $parent_index ] )
				? $index_to_post_id[ $parent_index ]
				: 0;
			$post_id      = $this->create_menu_item( $menu_term_id, $item_data, $parent_id );
			if ( $post_id > 0 ) {
				$index_to_post_id[ $idx ] = $post_id;
			}
		}
	}

	/**
	 * @param array<string, mixed> $item_data
	 */
	private function create_menu_item( int $menu_term_id, array $item_data, int $parent_id ): int {
		$classes = is_array( $item_data['classes'] ?? null ) ? $item_data['classes'] : array();
		$clean   = array();
		$count   = 0;
		foreach ( $classes as $cls ) {
			if ( $count >= 20 ) {
				break;
			}
			++$count;
			$clean[] = sanitize_html_class( (string) $cls );
		}

		$result = wp_update_nav_menu_item(
			$menu_term_id,
			0,
			array(
				'menu-item-title'       => isset( $item_data['title'] ) ? sanitize_text_field( (string) $item_data['title'] ) : '',
				'menu-item-url'         => isset( $item_data['url'] ) ? esc_url_raw( (string) $item_data['url'] ) : '',
				'menu-item-type'        => 'custom',
				'menu-item-status'      => 'publish',
				'menu-item-parent-id'   => absint( $parent_id ),
				'menu-item-position'    => isset( $item_data['menu_order'] ) ? absint( $item_data['menu_order'] ) : 0,
				'menu-item-target'      => isset( $item_data['target'] ) ? sanitize_text_field( (string) $item_data['target'] ) : '',
				'menu-item-attr-title'  => isset( $item_data['attr_title'] ) ? sanitize_text_field( (string) $item_data['attr_title'] ) : '',
				'menu-item-description' => isset( $item_data['description'] ) ? sanitize_text_field( (string) $item_data['description'] ) : '',
				'menu-item-xfn'         => isset( $item_data['xfn'] ) ? sanitize_text_field( (string) $item_data['xfn'] ) : '',
				'menu-item-classes'     => implode( ' ', $clean ),
			),
		);
		return is_wp_error( $result ) ? 0 : absint( $result );
	}

	/**
	 * @param array<string, mixed> $locations
	 * @param array<string, int>   $slug_to_term_id
	 */
	private function import_locations( array $locations, array $slug_to_term_id ): void {
		$new_locations = array();
		$count         = 0;
		foreach ( $locations as $menu_slug => $location_list ) {
			if ( $count >= self::MAX_LOCATIONS ) {
				break;
			}
			++$count;
			if ( ! is_array( $location_list ) ) {
				continue;
			}

			$term_id = $slug_to_term_id[ $menu_slug ] ?? 0;
			if ( $term_id < 1 ) {
				$menu_obj = wp_get_nav_menu_object( (string) $menu_slug );
				if ( $menu_obj && ! is_wp_error( $menu_obj ) ) {
					$term_id = (int) $menu_obj->term_id;
				}
			}
			if ( $term_id < 1 ) {
				continue;
			}

			$loc_count = 0;
			foreach ( $location_list as $location ) {
				if ( $loc_count >= 10 ) {
					break;
				}
				++$loc_count;
				$new_locations[ sanitize_text_field( (string) $location ) ] = absint( $term_id );
			}
		}
		set_theme_mod( 'nav_menu_locations', $new_locations );
	}

	/**
	 * @param array<string, mixed> $page_data
	 */
	private function import_block_page( array $page_data ): void {
		$title   = isset( $page_data['post_title'] ) ? sanitize_text_field( (string) $page_data['post_title'] ) : '';
		$slug    = isset( $page_data['post_name'] ) ? sanitize_title( (string) $page_data['post_name'] ) : '';
		$type    = isset( $page_data['post_type'] ) ? sanitize_text_field( (string) $page_data['post_type'] ) : 'page';
		$content = (string) ( $page_data['post_content'] ?? '' );

		if ( '' === $slug || '' === $title ) {
			return;
		}
		if ( false === strpos( $content, 'wp:blazing-sun/' ) ) {
			return;
		}
		if ( ! in_array( $type, array( 'page', 'post' ), true ) ) {
			$type = 'page';
		}

		$existing = get_page_by_path( $slug, OBJECT, $type );
		if ( $existing ) {
			wp_update_post(
				array(
					'ID'           => $existing->ID,
					'post_title'   => $title,
					'post_content' => $content,
				),
			);
			return;
		}
		wp_insert_post(
			array(
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_type'    => $type,
				'post_content' => $content,
				'post_status'  => 'publish',
			),
		);
	}
}
