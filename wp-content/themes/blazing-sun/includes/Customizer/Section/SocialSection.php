<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use WP_Customize_Manager;

final class SocialSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		$enabled = get_option( 'bs_social_icons_enabled', 'on' );
		if ( 'off' === $enabled || '0' === $enabled ) {
			return;
		}

		$wp_customize->add_section(
			'bs_social_section',
			array(
				'title'    => __( 'Social Icons', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 70,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_social_bg_color', 'Icon Background', 'bs_social_section', '#888888', '#555566' );
		$this->factory->range( $wp_customize, 'bs_social_icon_width', 'Icon Width', 'bs_social_section', 36, 12, 128 );
		$this->factory->range( $wp_customize, 'bs_social_icon_height', 'Icon Height', 'bs_social_section', 36, 12, 128 );

		$wp_customize->add_setting(
			'bs_social_share_enabled',
			array(
				'default'           => true,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				'transport'         => 'refresh',
			),
		);

		$wp_customize->add_setting(
			'bs_social_networks',
			array(
				'type'              => 'option',
				'default'           => '[]',
				'sanitize_callback' => array( $this->sanitizer, 'social_networks' ),
				'transport'         => 'postMessage',
			),
		);
	}
}
