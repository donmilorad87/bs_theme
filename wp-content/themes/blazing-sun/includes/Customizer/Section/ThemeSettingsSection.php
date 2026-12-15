<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\ControlFactory;
use BlazingSun\Customizer\Controls\ToggleSwitchControl;
use BlazingSun\Customizer\Support\PositionChoices;
use BlazingSun\Customizer\Support\Sanitizer;
use WP_Customize_Manager;

final class ThemeSettingsSection extends AbstractSection {

	public function __construct(
		ControlFactory $factory,
		Sanitizer $sanitizer,
		private readonly PositionChoices $positions,
	) {
		parent::__construct( $factory, $sanitizer );
	}

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section = 'bs_theme_settings_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Theme Settings', 'blazing-sun' ),
				'panel'    => 'bs_theme_panel',
				'priority' => 5,
			),
		);

		$this->factory->range( $wp_customize, 'bs_header_logo_height', 'Logo Height', $section, 60, 20, 300 );
		$this->factory->range( $wp_customize, 'bs_header_logo_margin_left', 'Logo Margin Left', $section, 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_header_logo_margin_right', 'Logo Margin Right', $section, 0, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_header_logo_margin_top', 'Logo Margin Top', $section, 10, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_header_logo_margin_bottom', 'Logo Margin Bottom', $section, 10, 0, 100 );
		$this->factory->range( $wp_customize, 'bs_container_max_width', 'Container Max Width', $section, 1200, 800, 1920 );

		$wp_customize->add_setting(
			'bs_theme_color_mode',
			array(
				'default'           => 'light',
				'sanitize_callback' => array( $this->sanitizer, 'theme_mode' ),
			),
		);
		$wp_customize->add_control(
			'bs_theme_color_mode',
			array(
				'label'   => __( 'Theme Mode', 'blazing-sun' ),
				'section' => $section,
				'type'    => 'radio',
				'choices' => array(
					'light' => __( 'Light', 'blazing-sun' ),
					'dark'  => __( 'Dark', 'blazing-sun' ),
				),
			),
		);

		$this->add_position_setting( $wp_customize, 'bs_theme_toggle_position', __( 'Toggle Position', 'blazing-sun' ), $section, 'header', 'toggle_position' );
		$this->add_position_setting( $wp_customize, 'bs_lang_switcher_position', __( 'Language Switcher Position', 'blazing-sun' ), $section, 'top_header', 'position' );
		$this->add_position_setting( $wp_customize, 'bs_auth_links_position', __( 'Auth Links Position', 'blazing-sun' ), $section, 'top_header', 'position' );
		$this->add_position_setting( $wp_customize, 'bs_search_position', __( 'Search Bar Position', 'blazing-sun' ), $section, 'header', 'position' );

		$wp_customize->add_setting(
			'bs_theme_toggle_enabled',
			array(
				'default'           => true,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				'transport'         => 'refresh',
			),
		);
		$wp_customize->add_control(
			new ToggleSwitchControl(
				$wp_customize,
				'bs_theme_toggle_enabled',
				array(
					'label'   => __( 'Show Light/Dark Toggle', 'blazing-sun' ),
					'section' => $section,
				),
			),
		);

		$this->factory->range( $wp_customize, 'bs_scroll_width', 'Scrollbar Width (px)', $section, 10, 4, 30 );
		$this->factory->range( $wp_customize, 'bs_scroll_radius', 'Scrollbar Thumb Radius (px)', $section, 6, 0, 20 );
		$this->factory->color_pair( $wp_customize, 'bs_scroll_track_color', 'Scrollbar Track', $section, '#F1F1F1', '#1E1E32' );
		$this->factory->color_pair( $wp_customize, 'bs_scroll_thumb_color', 'Scrollbar Thumb', $section, '#C1C1C1', '#3A3A4E' );
		$this->factory->color_pair( $wp_customize, 'bs_scroll_thumb_hover_color', 'Scrollbar Thumb (Hover)', $section, '#A8A8A8', '#50506A' );
	}

	private function add_position_setting(
		WP_Customize_Manager $wp_customize,
		string $id,
		string $label,
		string $section,
		string $default_value,
		string $sanitizer_method
	): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
				'sanitize_callback' => array( $this->sanitizer, $sanitizer_method ),
			),
		);
		$wp_customize->add_control(
			$id,
			array(
				'label'   => $label,
				'section' => $section,
				'type'    => 'select',
				'choices' => $this->positions->all(),
			),
		);
	}
}
