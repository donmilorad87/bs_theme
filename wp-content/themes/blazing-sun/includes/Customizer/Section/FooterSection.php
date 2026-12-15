<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class FooterSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_footer_section',
			array(
				'title'    => __( 'Footer', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 60,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_footer_bg_color', 'Background Color', 'bs_footer_section', '#333333', '#0D0D1A' );
		$this->factory->color_pair( $wp_customize, 'bs_footer_text_color', 'Text Color', 'bs_footer_section', '#999999', '#888888' );
		$this->factory->color_pair( $wp_customize, 'bs_footer_link_color', 'Link Color', 'bs_footer_section', '#CCCCCC', '#BBBBBB' );
		$this->factory->color_pair( $wp_customize, 'bs_footer_link_hover_color', 'Link Hover Color', 'bs_footer_section', '#FFFFFF', '#FFFFFF' );

		$wp_customize->add_setting(
			'bs_footer_columns',
			array(
				'default'           => 3,
				'sanitize_callback' => 'absint',
				'transport'         => 'refresh',
			),
		);
		$wp_customize->add_control(
			'bs_footer_columns',
			array(
				'label'   => __( 'Footer Columns', 'blazing-sun' ),
				'section' => 'bs_footer_section',
				'type'    => 'select',
				'choices' => array(
					2 => __( '2 Columns', 'blazing-sun' ),
					3 => __( '3 Columns', 'blazing-sun' ),
					4 => __( '4 Columns', 'blazing-sun' ),
					5 => __( '5 Columns', 'blazing-sun' ),
				),
			),
		);
	}
}
