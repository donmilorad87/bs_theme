<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\RangeControl;
use WP_Customize_Manager;

final class ParagraphSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section = 'bs_paragraph_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Paragraphs', 'blazing-sun' ),
				'panel'    => 'bs_typography_panel',
				'priority' => 60,
			),
		);

		$this->factory->range( $wp_customize, 'bs_paragraph_font_size', 'Font Size', $section, 16, 12, 24 );
		$this->factory->color_pair( $wp_customize, 'bs_paragraph_color', 'Color', $section, '#666666', '#B0B0B0' );
		$this->factory->checkbox( $wp_customize, 'bs_paragraph_bold', __( 'Bold', 'blazing-sun' ), $section, false );
		$this->factory->checkbox( $wp_customize, 'bs_paragraph_italic', __( 'Italic', 'blazing-sun' ), $section, false );
		$this->factory->transform_select( $wp_customize, 'bs_paragraph_transform', __( 'Text Transform', 'blazing-sun' ), $section, 'none' );

		$wp_customize->add_setting(
			'bs_paragraph_line_height',
			array(
				'default'           => 1.6,
				'sanitize_callback' => array( $this->sanitizer, 'float' ),
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new RangeControl(
				$wp_customize,
				'bs_paragraph_line_height',
				array(
					'label'       => __( 'Line Height', 'blazing-sun' ),
					'section'     => $section,
					'input_attrs' => array(
						'min'  => 1.0,
						'max'  => 3.0,
						'step' => 0.1,
					),
				),
			),
		);

		$this->factory->range( $wp_customize, 'bs_paragraph_margin_top', 'Margin Top', $section, 0, 0, 60 );
		$this->factory->range( $wp_customize, 'bs_paragraph_margin_right', 'Margin Right', $section, 0, 0, 60 );
		$this->factory->range( $wp_customize, 'bs_paragraph_margin_bottom', 'Margin Bottom', $section, 16, 0, 60 );
		$this->factory->range( $wp_customize, 'bs_paragraph_margin_left', 'Margin Left', $section, 0, 0, 60 );
	}
}
