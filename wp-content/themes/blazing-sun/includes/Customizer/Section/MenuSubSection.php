<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class MenuSubSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_menu_sub_section',
			array(
				'title'    => __( 'Main Menu - Submenus', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 40,
			),
		);

		$this->factory->range( $wp_customize, 'bs_menu_sub_font_size', 'Font Size', 'bs_menu_sub_section', 13, 10, 30 );
		$this->factory->color_pair( $wp_customize, 'bs_menu_sub_color', 'Text Color', 'bs_menu_sub_section', '#333333', '#E0E0E0' );
		$this->factory->style_checkboxes( $wp_customize, 'bs_menu_sub', 'Submenu', 'bs_menu_sub_section', false, false, true );
		$this->factory->range( $wp_customize, 'bs_menu_sub_margin_left', 'Margin Left', 'bs_menu_sub_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_menu_sub_margin_right', 'Margin Right', 'bs_menu_sub_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_menu_sub_margin_top', 'Margin Top', 'bs_menu_sub_section', 0, 0, 100 );

		$this->factory->color_pair( $wp_customize, 'bs_menu_sub_border_color', 'Border Color', 'bs_menu_sub_section', '#CCCCCC', '#3A3A4E' );
		$this->factory->range( $wp_customize, 'bs_menu_sub_border_width', 'Border Width', 'bs_menu_sub_section', 1, 0, 10 );

		$wp_customize->add_setting(
			'bs_menu_sub_border_style',
			array(
				'default'           => 'solid',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			'bs_menu_sub_border_style',
			array(
				'label'   => __( 'Border Style', 'blazing-sun' ),
				'section' => 'bs_menu_sub_section',
				'type'    => 'select',
				'choices' => array(
					'solid'  => __( 'Solid', 'blazing-sun' ),
					'dashed' => __( 'Dashed', 'blazing-sun' ),
					'dotted' => __( 'Dotted', 'blazing-sun' ),
					'none'   => __( 'None', 'blazing-sun' ),
				),
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_menu_sub_bg_color', 'Submenu Background', 'bs_menu_sub_section', '#FFFFFF', '#242438' );
		$this->factory->color_pair( $wp_customize, 'bs_menu_sub_hover_bg_color', 'Submenu Hover Background', 'bs_menu_sub_section', '#F7F7F7', '#2E2E44' );
	}
}
