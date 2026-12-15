<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class MenuTopSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_menu_top_section',
			array(
				'title'    => __( 'Main Menu - Top Level', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 30,
			),
		);

		$this->factory->range( $wp_customize, 'bs_menu_top_font_size', 'Font Size', 'bs_menu_top_section', 14, 10, 30 );
		$this->factory->color_pair( $wp_customize, 'bs_menu_top_color', 'Text Color', 'bs_menu_top_section', '#333333', '#E0E0E0' );
		$this->factory->style_checkboxes( $wp_customize, 'bs_menu_top', 'Menu', 'bs_menu_top_section', false, false, true );
		$this->factory->range( $wp_customize, 'bs_menu_top_margin_left', 'Margin Left', 'bs_menu_top_section', 10, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_menu_top_margin_right', 'Margin Right', 'bs_menu_top_section', 10, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_menu_top_margin_top', 'Margin Top', 'bs_menu_top_section', 0, 0, 100 );
		$this->factory->color_pair( $wp_customize, 'bs_menu_active_underline_color', 'Active Underline Color', 'bs_menu_top_section', '#FF6B35', '#FF8C5A' );
	}
}
