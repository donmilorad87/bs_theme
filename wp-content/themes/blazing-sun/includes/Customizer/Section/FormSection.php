<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class FormSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_form_section',
			array(
				'title'    => __( 'Forms', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 65,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_form_input_bg_color', 'Input Background', 'bs_form_section', '#FFFFFF', '#1E1E32' );
		$this->factory->color_pair( $wp_customize, 'bs_form_input_border_color', 'Input Border Color', 'bs_form_section', '#DDDDDD', '#3A3A4E' );
		$this->factory->color_pair( $wp_customize, 'bs_form_submit_hover_color', 'Submit Hover Color', 'bs_form_section', '#E55A28', '#C44A1E' );
	}
}
