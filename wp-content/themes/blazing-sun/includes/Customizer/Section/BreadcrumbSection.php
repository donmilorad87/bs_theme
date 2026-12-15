<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class BreadcrumbSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		if ( ! bs_normalize_boolean( get_option( 'bs_seo_global_breadcrumb_enabled', '' ) ) ) {
			return;
		}

		$wp_customize->add_section(
			'bs_breadcrumb_section',
			array(
				'title'    => __( 'Breadcrumbs', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 50,
			),
		);

		$this->factory->range( $wp_customize, 'bs_breadcrumb_font_size', 'Font Size', 'bs_breadcrumb_section', 14, 10, 24 );

		$wp_customize->add_setting(
			'bs_breadcrumb_transform',
			array(
				'default'           => 'none',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			'bs_breadcrumb_transform',
			array(
				'label'   => __( 'Text Transform', 'blazing-sun' ),
				'section' => 'bs_breadcrumb_section',
				'type'    => 'select',
				'choices' => array(
					'none'       => __( 'None', 'blazing-sun' ),
					'capitalize' => __( 'Capitalize', 'blazing-sun' ),
					'uppercase'  => __( 'Uppercase', 'blazing-sun' ),
					'lowercase'  => __( 'Lowercase', 'blazing-sun' ),
				),
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_breadcrumb_color', 'Link Color', 'bs_breadcrumb_section', '#999999', '#888888' );
		$this->factory->color_pair( $wp_customize, 'bs_breadcrumb_active_color', 'Active Color', 'bs_breadcrumb_section', '#333333', '#E0E0E0' );
		$this->factory->checkbox( $wp_customize, 'bs_breadcrumb_active_bold', __( 'Active Bold', 'blazing-sun' ), 'bs_breadcrumb_section', true );
		$this->factory->checkbox( $wp_customize, 'bs_breadcrumb_active_underline', __( 'Active Underline', 'blazing-sun' ), 'bs_breadcrumb_section', false );
	}
}
