<?php
/**
 * ExportCollector — gathers every piece of theme state that the admin
 * "Export" tool serialises into a portable JSON bundle.
 *
 * Bundles: theme_mods with their customizer defaults, whitelisted
 * options, widget instances + sidebar layouts, nav menus with their
 * items, and any pages that use blazing-sun blocks.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class ExportCollector {

	private const MAX_THEME_MODS   = 300;
	private const MAX_OPTIONS      = 20;
	private const MAX_SIDEBARS     = 260;
	private const MAX_WIDGET_TYPES = 20;
	private const MAX_MENU_ITEMS   = 200;
	private const MAX_MENUS        = 20;
	private const MAX_LOCATIONS    = 20;
	private const MAX_POSTS        = 100;

	private const OPTION_KEYS = array(
		'bs_contact_point',
		'bs_social_networks',
		'bs_social_icons_enabled',
		'bs_contact_pointers',
		'bs_email_config',
		'bs_email_enabled',
		'bs_email_template_enabled',
		'bs_jwt_auth',
		'blogname',
		'blogdescription',
		'site_icon',
	);

	public function __construct( private readonly CustomizerDefaultsProvider $defaults ) {}

	/**
	 * @return array<string, mixed>
	 */
	public function theme_mods(): array {
		$defaults   = $this->defaults->all();
		$theme_mods = array();
		$count      = 0;
		foreach ( $defaults as $key => $default ) {
			if ( $count >= self::MAX_THEME_MODS ) {
				break;
			}
			++$count;
			$theme_mods[ $key ] = get_theme_mod( (string) $key, $default );
		}
		$theme_mods['custom_logo']        = get_theme_mod( 'custom_logo', 0 );
		$theme_mods['nav_menu_locations'] = get_theme_mod( 'nav_menu_locations', array() );
		return $theme_mods;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function options(): array {
		$options = array();
		$count   = 0;
		foreach ( self::OPTION_KEYS as $key ) {
			if ( $count >= self::MAX_OPTIONS ) {
				break;
			}
			++$count;
			$options[ $key ] = get_option( $key, '' );
		}
		return $options;
	}

	/**
	 * @return array{sidebars:array<string, mixed>, instances:array<string, mixed>}
	 */
	public function widgets(): array {
		$sidebars_raw = get_option( 'sidebars_widgets', array() );
		if ( ! is_array( $sidebars_raw ) ) {
			$sidebars_raw = array();
		}

		$sidebars       = array();
		$theme_sidebars = $this->theme_sidebar_ids();
		$count          = 0;
		foreach ( $theme_sidebars as $sidebar_id ) {
			if ( $count >= self::MAX_SIDEBARS ) {
				break;
			}
			++$count;
			if ( isset( $sidebars_raw[ $sidebar_id ] ) && is_array( $sidebars_raw[ $sidebar_id ] ) ) {
				$sidebars[ $sidebar_id ] = $sidebars_raw[ $sidebar_id ];
			}
		}

		$instances = array();
		$types     = $this->widget_types_from_sidebars( $sidebars );
		$type_c    = 0;
		foreach ( $types as $type ) {
			if ( $type_c >= self::MAX_WIDGET_TYPES ) {
				break;
			}
			++$type_c;
			$data = get_option( 'widget_' . $type, array() );
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( 'bs_menu' === $type ) {
				$data = $this->enrich_menu_widgets_with_slugs( $data );
			}
			$instances[ $type ] = $data;
		}

		return array(
			'sidebars'  => $sidebars,
			'instances' => $instances,
		);
	}

	/**
	 * @return array{menus:array<int, array<string, mixed>>, locations:array<string, array<int, string>>}
	 */
	public function nav_menus(): array {
		$menus = array();
		$count = 0;
		foreach ( wp_get_nav_menus() as $menu ) {
			if ( $count >= self::MAX_MENUS ) {
				break;
			}
			++$count;
			$menus[] = array(
				'name'  => $menu->name,
				'slug'  => $menu->slug,
				'items' => $this->menu_items( (int) $menu->term_id ),
			);
		}
		return array(
			'menus'     => $menus,
			'locations' => $this->location_map(),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function block_content(): array {
		$posts = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_POSTS,
			),
		);
		$out   = array();
		$count = 0;
		foreach ( $posts as $post ) {
			if ( $count >= self::MAX_POSTS ) {
				break;
			}
			++$count;
			if ( false === strpos( $post->post_content, 'wp:blazing-sun/' ) ) {
				continue;
			}
			$out[] = array(
				'post_title'   => $post->post_title,
				'post_name'    => $post->post_name,
				'post_type'    => $post->post_type,
				'post_content' => $post->post_content,
			);
		}
		return $out;
	}

	/**
	 * @return array<int, string>
	 */
	private function theme_sidebar_ids(): array {
		$ids = array(
			'top-bar',
			'footer-column-1',
			'footer-column-2',
			'footer-column-3',
			'footer-column-4',
			'footer-column-5',
			'before-footer',
			'after-footer',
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
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	private function enrich_menu_widgets_with_slugs( array $data ): array {
		$count = 0;
		foreach ( $data as $key => $instance ) {
			if ( $count >= 50 ) {
				break;
			}
			++$count;
			if ( ! is_array( $instance ) || ! isset( $instance['nav_menu'] ) ) {
				continue;
			}
			$term_id = absint( $instance['nav_menu'] );
			if ( $term_id < 1 ) {
				continue;
			}
			$menu_obj = wp_get_nav_menu_object( $term_id );
			if ( $menu_obj && ! is_wp_error( $menu_obj ) ) {
				$data[ $key ]['_bs_menu_slug'] = $menu_obj->slug;
			}
		}
		return $data;
	}

	/**
	 * @param array<string, mixed> $sidebars
	 * @return array<int, string>
	 */
	private function widget_types_from_sidebars( array $sidebars ): array {
		$types = array();
		$count = 0;
		foreach ( $sidebars as $widgets ) {
			if ( ! is_array( $widgets ) ) {
				continue;
			}
			foreach ( $widgets as $widget_id ) {
				if ( $count >= 100 ) {
					break 2;
				}
				++$count;
				$type = $this->parse_widget_type( (string) $widget_id );
				if ( '' !== $type && ! in_array( $type, $types, true ) ) {
					$types[] = $type;
				}
			}
		}
		return $types;
	}

	private function parse_widget_type( string $widget_id ): string {
		$last_dash = strrpos( $widget_id, '-' );
		return false === $last_dash ? '' : substr( $widget_id, 0, $last_dash );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function menu_items( int $menu_term_id ): array {
		$items_raw = wp_get_nav_menu_items( $menu_term_id, array( 'update_post_term_cache' => false ) );
		if ( ! is_array( $items_raw ) ) {
			return array();
		}

		$id_to_index = array();
		$count       = 0;
		foreach ( $items_raw as $item ) {
			if ( $count >= self::MAX_MENU_ITEMS ) {
				break;
			}
			$id_to_index[ (int) $item->ID ] = $count;
			++$count;
		}

		$items = array();
		$count = 0;
		foreach ( $items_raw as $item ) {
			if ( $count >= self::MAX_MENU_ITEMS ) {
				break;
			}
			++$count;
			$parent_id    = absint( $item->menu_item_parent );
			$parent_index = $id_to_index[ $parent_id ] ?? -1;
			$items[]      = array(
				'title'        => $item->title,
				'url'          => $item->url,
				'type'         => $item->type,
				'object'       => $item->object,
				'parent_index' => $parent_index,
				'menu_order'   => $item->menu_order,
				'classes'      => is_array( $item->classes ) ? $item->classes : array(),
				'target'       => $item->target,
				'attr_title'   => $item->attr_title,
				'description'  => $item->description,
				'xfn'          => $item->xfn,
			);
		}
		return $items;
	}

	/**
	 * @return array<string, array<int, string>>
	 */
	private function location_map(): array {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		if ( ! is_array( $locations ) ) {
			return array();
		}
		$map   = array();
		$count = 0;
		foreach ( $locations as $location => $term_id ) {
			if ( $count >= self::MAX_LOCATIONS ) {
				break;
			}
			++$count;
			$term_id = absint( $term_id );
			if ( $term_id < 1 ) {
				continue;
			}
			$menu_obj = wp_get_nav_menu_object( $term_id );
			if ( ! $menu_obj || is_wp_error( $menu_obj ) ) {
				continue;
			}
			$slug = $menu_obj->slug;
			if ( ! isset( $map[ $slug ] ) ) {
				$map[ $slug ] = array();
			}
			$map[ $slug ][] = sanitize_text_field( (string) $location );
		}
		return $map;
	}
}
