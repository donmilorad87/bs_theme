<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\RangeControl;
use WP_Customize_Manager;

final class EmailTemplateSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		if ( ! bs_normalize_boolean( get_option( 'bs_email_enabled', 'on' ) ) ) {
			return;
		}
		$template_enabled = get_option( 'bs_email_template_enabled', 'on' );
		if ( 'off' === $template_enabled || '0' === $template_enabled ) {
			return;
		}

		$section = 'bs_email_template_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Email Template', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 73,
			),
		);

		$this->factory->range( $wp_customize, 'bs_email_title_font_size', 'Title Font Size', $section, 24, 14, 48 );
		$this->factory->color_pair( $wp_customize, 'bs_email_title_color', 'Title Color', $section, '#333333', '#E0E0E0' );
		$this->factory->checkbox( $wp_customize, 'bs_email_title_bold', __( 'Title Bold', 'blazing-sun' ), $section, true );
		$this->factory->transform_select( $wp_customize, 'bs_email_title_transform', __( 'Title Transform', 'blazing-sun' ), $section, 'none' );

		$this->factory->range( $wp_customize, 'bs_email_text_font_size', 'Text Font Size', $section, 15, 12, 24 );
		$this->factory->color_pair( $wp_customize, 'bs_email_text_color', 'Text Color', $section, '#555555', '#B0B0B0' );

		$wp_customize->add_setting(
			'bs_email_text_line_height',
			array(
				'default'           => 1.6,
				'sanitize_callback' => array( $this->sanitizer, 'float' ),
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new RangeControl(
				$wp_customize,
				'bs_email_text_line_height',
				array(
					'label'       => __( 'Text Line Height', 'blazing-sun' ),
					'section'     => $section,
					'input_attrs' => array(
						'min'  => 1.0,
						'max'  => 3.0,
						'step' => 0.1,
					),
				),
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_email_border_color', 'Border Color', $section, '#E5E5E5', '#333333' );
		$this->factory->color_pair( $wp_customize, 'bs_email_bg_color', 'Background Color', $section, '#FFFFFF', '#1A1A2E' );
		$this->factory->color_pair( $wp_customize, 'bs_email_accent_color', 'Accent Color', $section, '#FF6B35', '#FF8C5A' );
	}
}
