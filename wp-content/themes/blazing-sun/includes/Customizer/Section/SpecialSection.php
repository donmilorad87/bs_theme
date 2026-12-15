<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class SpecialSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section = 'bs_special_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Special Text', 'blazing-sun' ),
				'panel'    => 'bs_typography_panel',
				'priority' => 70,
			),
		);

		$this->factory->range( $wp_customize, 'bs_special_font_size', 'Font Size', $section, 16, 12, 24 );
		$this->factory->color_pair( $wp_customize, 'bs_special_color', 'Color', $section, '#333333', '#D0D0D0' );
		$this->factory->checkbox( $wp_customize, 'bs_special_bold', __( 'Bold', 'blazing-sun' ), $section, true );
		$this->factory->checkbox( $wp_customize, 'bs_special_italic', __( 'Italic', 'blazing-sun' ), $section, false );
		$this->factory->transform_select( $wp_customize, 'bs_special_transform', __( 'Text Transform', 'blazing-sun' ), $section, 'none' );
	}
}
