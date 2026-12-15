<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\TranslationControl;
use WP_Customize_Manager;

final class TopbarSection extends AbstractSection {

	public function register( WP_Customize_Manager $wp_customize ): void {
		if ( empty( get_theme_mod( 'bs_topbar_enabled', true ) ) ) {
			return;
		}

		$wp_customize->add_section(
			'bs_topbar_section',
			array(
				'title'    => __( 'Top Bar', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 10,
			),
		);

		$this->factory->color_pair( $wp_customize, 'bs_topbar_bg_color', 'Background Color', 'bs_topbar_section', '#FF6B35', '#D45A2B' );
		/* Call Label */
		$wp_customize->add_setting(
			'bs_topbar_text1_content',
			array(
				'default'           => 'CALL US NOW!',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new TranslationControl(
				$wp_customize,
				'bs_topbar_text1_content',
				array(
					'label'   => __( 'Call Label', 'blazing-sun' ),
					'section' => 'bs_topbar_section',
				),
			),
		);

		$this->factory->range( $wp_customize, 'bs_topbar_text1_size', 'Call Label Size', 'bs_topbar_section', 14, 10, 30 );
		$this->factory->color_pair( $wp_customize, 'bs_topbar_text1_color', 'Call Label Color', 'bs_topbar_section', '#FFFFFF', '#FFFFFF' );
		$this->factory->style_checkboxes( $wp_customize, 'bs_topbar_text1', 'Call Label', 'bs_topbar_section', true, false, false );
		$this->factory->range( $wp_customize, 'bs_topbar_text1_margin_left', 'Call Label Margin Left', 'bs_topbar_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_topbar_text1_margin_right', 'Call Label Margin Right', 'bs_topbar_section', 10, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_topbar_text1_margin_top', 'Call Label Margin Top', 'bs_topbar_section', 0, 0, 100 );

		/* Phone Number */
		$wp_customize->add_setting(
			'bs_topbar_text2_content',
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new TranslationControl(
				$wp_customize,
				'bs_topbar_text2_content',
				array(
					'label'       => __( 'Phone Number', 'blazing-sun' ),
					'description' => __( 'Leave empty to use the phone from Admin Settings.', 'blazing-sun' ),
					'section'     => 'bs_topbar_section',
				),
			),
		);

		$this->factory->range( $wp_customize, 'bs_topbar_text2_size', 'Phone Number Size', 'bs_topbar_section', 14, 10, 30 );
		$this->factory->color_pair( $wp_customize, 'bs_topbar_text2_color', 'Phone Number Color', 'bs_topbar_section', '#FFFFFF', '#FFFFFF' );
		$this->factory->style_checkboxes( $wp_customize, 'bs_topbar_text2', 'Phone Number', 'bs_topbar_section', false, false, false );
		$this->factory->range( $wp_customize, 'bs_topbar_text2_margin_left', 'Phone Number Margin Left', 'bs_topbar_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_topbar_text2_margin_right', 'Phone Number Margin Right', 'bs_topbar_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_topbar_text2_margin_top', 'Phone Number Margin Top', 'bs_topbar_section', 0, 0, 100 );

		/* Top Bar Menu */
		$this->factory->range( $wp_customize, 'bs_topbar_links_size', 'Top Bar Menu Font Size', 'bs_topbar_section', 14, 10, 30 );
		$this->factory->color_pair( $wp_customize, 'bs_topbar_links_color', 'Top Bar Menu Color', 'bs_topbar_section', '#FFFFFF', '#FFFFFF' );
		$this->factory->color_pair( $wp_customize, 'bs_topbar_links_hover_color', 'Top Bar Menu Hover Color', 'bs_topbar_section', '#CCCCCC', '#FFB088' );
		$this->factory->style_checkboxes( $wp_customize, 'bs_topbar_links', 'Top Bar Menu', 'bs_topbar_section', true, false, true );
		$this->factory->range( $wp_customize, 'bs_topbar_links_margin_left', 'Top Bar Menu Margin Left', 'bs_topbar_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_topbar_links_margin_right', 'Top Bar Menu Margin Right', 'bs_topbar_section', 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_topbar_links_margin_top', 'Top Bar Menu Margin Top', 'bs_topbar_section', 0, 0, 100 );
	}
}
