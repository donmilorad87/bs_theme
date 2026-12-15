<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class SearchSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		if ( ! bs_normalize_boolean( get_option( 'bs_search_enabled', '1' ) ) ) {
			return;
		}

		$section = 'bs_search_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Search', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 10,
			),
		);

		$wp_customize->add_setting(
			'bs_search_placeholder',
			array(
				'default'           => __( 'Search...', 'blazing-sun' ),
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			'bs_search_placeholder',
			array(
				'label'   => __( 'Input Placeholder', 'blazing-sun' ),
				'section' => $section,
				'type'    => 'text',
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_search_bg_color', 'Input Background', $section, '#FFFFFF', '#1E1E32' );
		$this->factory->color_pair( $wp_customize, 'bs_search_text_color', 'Input Text', $section, '#333333', '#E0E0E0' );
		$this->factory->color_pair( $wp_customize, 'bs_search_border_color', 'Input Border', $section, '#DDDDDD', '#3A3A4E' );
		$this->factory->color_pair( $wp_customize, 'bs_search_focus_color', 'Focus Ring', $section, '#FF6B35', '#FF8C5A' );
		$this->factory->color_pair( $wp_customize, 'bs_search_placeholder_color', 'Placeholder', $section, '#999999', '#6B6B7A' );
		$this->factory->color_pair( $wp_customize, 'bs_search_icon_color', 'Icon Fill', $section, '#6B7280', '#9CA3AF' );
		$this->factory->color_pair( $wp_customize, 'bs_search_dd_bg_color', 'Dropdown Background', $section, '#FFFFFF', '#1E1E32' );
		$this->factory->color_pair( $wp_customize, 'bs_search_dd_border_color', 'Dropdown Border', $section, '#EEEEEE', '#2A2A3E' );
		$this->factory->color_pair( $wp_customize, 'bs_search_hover_bg_color', 'Item Hover Background', $section, '#F7F7F7', '#2E2E44' );
		$this->factory->color_pair( $wp_customize, 'bs_search_title_color', 'Dropdown Title', $section, '#333333', '#E0E0E0' );
		$this->factory->color_pair( $wp_customize, 'bs_search_excerpt_color', 'Dropdown Excerpt', $section, '#808080', '#888888' );
		$this->factory->color_pair( $wp_customize, 'bs_search_highlight_bg_color', 'Matched-word Highlight Background', $section, '#FFE4D6', '#4A2A1C' );
		$this->factory->color_pair( $wp_customize, 'bs_search_highlight_color', 'Matched-word Highlight Text', $section, '#FF6B35', '#FF8C5A' );
	}
}
