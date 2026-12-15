<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\TranslationControl;
use WP_Customize_Manager;
use WP_Customize_Media_Control;

final class BackToTopSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		if ( empty( get_theme_mod( 'bs_back_to_top_enabled', true ) ) ) {
			return;
		}

		$wp_customize->add_section(
			'bs_back_to_top_section',
			array(
				'title'    => __( 'Back to Top', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 72,
			),
		);

		$wp_customize->add_setting(
			'bs_back_to_top_enabled',
			array(
				'default'           => true,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				'transport'         => 'postMessage',
			),
		);

		$wp_customize->add_setting(
			'bs_back_to_top_label',
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new TranslationControl(
				$wp_customize,
				'bs_back_to_top_label',
				array(
					'label'   => __( 'Button Label', 'blazing-sun' ),
					'section' => 'bs_back_to_top_section',
				),
			),
		);

		$wp_customize->add_setting(
			'bs_back_to_top_icon',
			array(
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new WP_Customize_Media_Control(
				$wp_customize,
				'bs_back_to_top_icon',
				array(
					'label'     => __( 'Custom Icon', 'blazing-sun' ),
					'section'   => 'bs_back_to_top_section',
					'mime_type' => 'image',
				),
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_back_to_top_bg_color', 'Background Color', 'bs_back_to_top_section', '#FF6B35', '#D45A2B' );
		$this->factory->color_pair( $wp_customize, 'bs_back_to_top_border_color', 'Border Color', 'bs_back_to_top_section', '#E5E5E5', '#333333' );
		$this->factory->range( $wp_customize, 'bs_back_to_top_border_width', 'Border Width', 'bs_back_to_top_section', 1, 0, 5 );
		$this->factory->range( $wp_customize, 'bs_back_to_top_border_radius', 'Border Radius', 'bs_back_to_top_section', 8, 0, 50 );

		$wp_customize->add_setting(
			'bs_back_to_top_position',
			array(
				'default'           => 'right',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			'bs_back_to_top_position',
			array(
				'label'   => __( 'Position', 'blazing-sun' ),
				'section' => 'bs_back_to_top_section',
				'type'    => 'radio',
				'choices' => array(
					'left'  => __( 'Left', 'blazing-sun' ),
					'right' => __( 'Right', 'blazing-sun' ),
				),
			),
		);
	}
}
