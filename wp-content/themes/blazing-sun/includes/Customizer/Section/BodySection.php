<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class BodySection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			'bs_body_section',
			array(
				'title'    => __( 'Body / Background', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 55,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_body_bg_color', 'Background Color', 'bs_body_section', '#FFFFFF', '#16162A' );
	}
}
