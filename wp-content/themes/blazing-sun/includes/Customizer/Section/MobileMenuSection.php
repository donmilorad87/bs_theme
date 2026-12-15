<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class MobileMenuSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_mobile_menu_section',
			array(
				'title'    => __( 'Mobile Menu', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 45,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_mobile_menu_bg_color', 'Background Color', 'bs_mobile_menu_section', '#FFFFFF', '#1A1A2E' );
		$this->factory->color_pair( $wp_customize, 'bs_mobile_menu_border_color', 'Border Color', 'bs_mobile_menu_section', '#EEEEEE', '#2A2A3E' );
		$this->factory->range( $wp_customize, 'bs_mobile_menu_border_width', 'Border Width', 'bs_mobile_menu_section', 1, 0, 5 );
	}
}
