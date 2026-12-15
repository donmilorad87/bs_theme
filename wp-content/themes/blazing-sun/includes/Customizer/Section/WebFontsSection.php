<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\FontFamilyControl;
use BlazingSun\Customizer\Controls\FontWeightsControl;
use BlazingSun\Customizer\Controls\ToggleSwitchControl;
use WP_Customize_Manager;

final class WebFontsSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section = 'bs_web_fonts_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Web Fonts', 'blazing-sun' ),
				'panel'    => 'bs_typography_panel',
				'priority' => 1,
			),
		);

		$wp_customize->add_setting(
			'bs_font_enabled',
			array(
				'default'           => false,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new ToggleSwitchControl(
				$wp_customize,
				'bs_font_enabled',
				array(
					'label'   => __( 'Enable Web Fonts', 'blazing-sun' ),
					'section' => $section,
				),
			),
		);

		$wp_customize->add_setting(
			'bs_font_family',
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new FontFamilyControl(
				$wp_customize,
				'bs_font_family',
				array(
					'label'       => __( 'Font Family', 'blazing-sun' ),
					'description' => __( 'Select a Google Font.', 'blazing-sun' ),
					'section'     => $section,
				),
			),
		);

		$wp_customize->add_setting(
			'bs_font_weights',
			array(
				'default'           => '400',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new FontWeightsControl(
				$wp_customize,
				'bs_font_weights',
				array(
					'label'       => __( 'Font Weights', 'blazing-sun' ),
					'description' => __( 'Select which weights to download.', 'blazing-sun' ),
					'section'     => $section,
				),
			),
		);

		$wp_customize->add_setting(
			'bs_font_face_css',
			array(
				'default'           => '',
				'sanitize_callback' => 'wp_kses_post',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_setting(
			'bs_font_prev_family',
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
	}
}
