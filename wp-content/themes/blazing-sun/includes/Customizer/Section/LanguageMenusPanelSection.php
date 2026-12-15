<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\CustomizerSection;
use WP_Customize_Manager;

/**
 * LanguageMenusPanelSection — one section per enabled language, each with
 * dropdowns to assign menus to that language's menu locations.
 *
 * Registration is skipped unless (a) multilang is enabled, (b) the language
 * manager helper exists, and (c) at least 2 languages are configured.
 */
final class LanguageMenusPanelSection implements CustomizerSection {

	private const MAX_LANGUAGES = 50;
	private const MAX_MENUS     = 200;
	private const MAX_LOCATIONS = 3;

	public function register( WP_Customize_Manager $wp_customize ): void {
		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			return;
		}
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return;
		}

		$manager   = bs_get_language_manager();
		$languages = $manager->get_enabled();
		if ( count( $languages ) < 2 ) {
			return;
		}

		$wp_customize->add_panel(
			'bs_language_menus_panel',
			array(
				'title'    => __( 'Language Menus', 'blazing-sun' ),
				'priority' => 2,
			),
		);

		$menu_choices = $this->build_menu_choices();
		$locations    = array(
			'main-menu'             => __( 'Main Menu', 'blazing-sun' ),
			'top-bar-menu'          => __( 'Top Bar Menu', 'blazing-sun' ),
			'footer-copyright-menu' => __( 'Footer Copyright Menu', 'blazing-sun' ),
		);

		$lang_count = 0;
		foreach ( $languages as $lang ) {
			if ( $lang_count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$lang_count;
			$this->register_language_section( $wp_customize, $lang, $locations, $menu_choices );
		}
	}

	/**
	 * @return array<int, string>
	 */
	private function build_menu_choices(): array {
		$choices = array( 0 => __( '--- Select ---', 'blazing-sun' ) );
		$menus   = wp_get_nav_menus();
		$count   = 0;
		foreach ( $menus as $menu ) {
			if ( $count >= self::MAX_MENUS ) {
				break;
			}
			++$count;
			$choices[ $menu->term_id ] = $menu->name;
		}
		return $choices;
	}

	/**
	 * @param array<string, mixed>   $lang
	 * @param array<string, string>  $locations
	 * @param array<int, string>     $menu_choices
	 */
	private function register_language_section(
		WP_Customize_Manager $wp_customize,
		array $lang,
		array $locations,
		array $menu_choices
	): void {
		$iso2       = sanitize_key( (string) $lang['iso2'] );
		$section_id = 'bs_lang_menu_' . $iso2;

		$wp_customize->add_section(
			$section_id,
			array(
				'title' => (string) $lang['native_name'],
				'panel' => 'bs_language_menus_panel',
			),
		);

		$location_count = 0;
		foreach ( $locations as $base_slug => $base_label ) {
			if ( $location_count >= self::MAX_LOCATIONS ) {
				break;
			}
			++$location_count;

			$setting_id = 'nav_menu_locations[' . $base_slug . '-' . $iso2 . ']';

			$wp_customize->add_setting(
				$setting_id,
				array(
					'default'           => 0,
					'type'              => 'theme_mod',
					'sanitize_callback' => 'absint',
				),
			);
			$wp_customize->add_control(
				$setting_id,
				array(
					'label'   => $base_label,
					'section' => $section_id,
					'type'    => 'select',
					'choices' => $menu_choices,
				),
			);
		}
	}
}
