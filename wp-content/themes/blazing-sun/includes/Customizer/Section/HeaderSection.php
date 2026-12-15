<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class HeaderSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_header_section',
			array(
				'title'    => __( 'Header', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 20,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_header_bg_color', 'Background Color', 'bs_header_section', '#FFFFFF', '#1A1A2E' );
		$this->factory->color_pair( $wp_customize, 'bs_header_border_color', 'Border Color', 'bs_header_section', '#EEEEEE', '#2A2A3E' );
		$this->factory->color_pair( $wp_customize, 'bs_site_title_color', 'Site Title Color', 'bs_header_section', '#333333', '#E0E0E0' );
	}
}
