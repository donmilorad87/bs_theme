<?php
/**
 * ThemeSetupSubscriber — runs on `after_setup_theme` to register every
 * WordPress feature the theme opts into: menu locations (with optional
 * per-language variants), core theme supports, custom logo options, and
 * the content-width global.
 *
 * When multilang is disabled we also sync default-language menu slots
 * back into the base menu locations so the site keeps working after a
 * languages-off toggle.
 *
 * @package BlazingSun\Theme\Setup
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Setup;

use BlazingSun\Hooks\HookSubscriberInterface;

final class ThemeSetupSubscriber implements HookSubscriberInterface {

	private const MAX_LANGUAGES = 50;

	public function get_subscribed_hooks(): array {
		return array(
			'after_setup_theme' => array(
				array( 'theme_setup' ),
				array( 'content_width', 0 ),
			),
		);
	}

	public function theme_setup(): void {
		load_theme_textdomain( 'blazing-sun', get_template_directory() . '/languages' );

		add_theme_support( 'automatic-feed-links' );
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );

		// The Site Editor draws the header and footer with the site's own stylesheet.
		if ( 'site-editor.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			add_theme_support( 'editor-styles' );
			add_editor_style( 'assets/frontend/css/app.css' );
		}

		$languages_enabled = function_exists( 'bs_languages_enabled' ) ? bs_languages_enabled() : true;
		if ( ! $languages_enabled ) {
			register_nav_menus(
				array(
					'main-menu'             => __( 'Main Menu', 'blazing-sun' ),
					'top-bar-menu'          => __( 'Top Bar Menu', 'blazing-sun' ),
					'footer-copyright-menu' => __( 'Footer Copyright Menu', 'blazing-sun' ),
				),
			);
			$this->sync_default_menu_locations();
		} else {
			register_nav_menus( $this->build_language_menu_locations() );
		}

		add_theme_support(
			'html5',
			array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption' ),
		);

		add_theme_support(
			'custom-logo',
			array(
				'height'      => 250,
				'width'       => 250,
				'flex-width'  => true,
				'flex-height' => true,
			),
		);
	}

	public function content_width(): void {
		$GLOBALS['content_width'] = apply_filters( 'bs_content_width', 1200 );
	}

	/**
	 * @return array<string, string>
	 */
	private function build_language_menu_locations(): array {
		$bases = array( 'main-menu', 'top-bar-menu', 'footer-copyright-menu' );
		$langs = array();
		if ( function_exists( 'bs_get_language_manager' ) ) {
			$langs = bs_get_language_manager()->get_enabled();
		}
		if ( empty( $langs ) ) {
			$langs = array(
				array(
					'iso2'        => 'en',
					'native_name' => 'English',
				),
			);
		}

		$locations = array();
		$count     = 0;
		foreach ( $langs as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			$base_count = 0;
			foreach ( $bases as $base ) {
				if ( $base_count >= 3 ) {
					break;
				}
				++$base_count;
				$locations[ $base . '-' . $lang['iso2'] ] = sprintf(
					'%s (%s)',
					ucwords( str_replace( '-', ' ', $base ) ),
					$lang['native_name'],
				);
			}
		}
		return $locations;
	}

	private function sync_default_menu_locations(): void {
		$locations = get_theme_mod( 'nav_menu_locations', array() );
		if ( ! is_array( $locations ) ) {
			return;
		}
		$default_iso2 = $this->default_language_iso2();
		$changed      = false;
		foreach ( array( 'main-menu', 'top-bar-menu', 'footer-copyright-menu' ) as $base ) {
			if ( absint( $locations[ $base ] ?? 0 ) > 0 ) {
				continue;
			}
			$lang_menu_id = absint( $locations[ $base . '-' . $default_iso2 ] ?? 0 );
			if ( $lang_menu_id > 0 ) {
				$locations[ $base ] = $lang_menu_id;
				$changed            = true;
			}
		}
		if ( $changed ) {
			set_theme_mod( 'nav_menu_locations', $locations );
		}
	}

	private function default_language_iso2(): string {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return 'en';
		}
		$default = bs_get_language_manager()->get_default();
		if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
			return sanitize_key( (string) $default['iso2'] );
		}
		return 'en';
	}
}
