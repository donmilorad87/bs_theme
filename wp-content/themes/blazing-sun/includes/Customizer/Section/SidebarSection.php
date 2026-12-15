<?php
/**
 * SidebarSection — Customizer → BS Theme Settings → Sidebars: the global
 * left and right sidebars (on/off, page types, width) and sticky.
 * Their content is edited in Appearance → Sidebars.
 *
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\RangeControl;
use BlazingSun\Customizer\Controls\ToggleSwitchControl;
use BlazingSun\Sidebar\GlobalSidebars;
use BlazingSun\Sidebar\LayoutRules;
use BlazingSun\Sidebar\LayoutSettings;
use WP_Customize_Manager;

final class SidebarSection extends AbstractSection {

	private const SECTION = 'bs_sidebars_section';

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_section(
			self::SECTION,
			array(
				'title'       => __( 'Sidebars', 'blazing-sun' ),
				'panel'       => 'bs_theme_panel',
				'priority'    => 6,
				'description' => sprintf(
					/* translators: %s: link to the Sidebars screen. */
					__( 'Where the left and right sidebars show. Write their content in %s. Every page and post can change this in the "Page layout" panel of its editor.', 'blazing-sun' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=' . GlobalSidebars::POST_TYPE ) ) . '" target="_blank">' . esc_html__( 'Appearance → Sidebars', 'blazing-sun' ) . '</a>'
				),
			),
		);

		$this->side( $wp_customize, 'left', __( 'Show the left sidebar', 'blazing-sun' ), __( 'Left sidebar width (px)', 'blazing-sun' ) );
		$this->side( $wp_customize, 'right', __( 'Show the right sidebar', 'blazing-sun' ), __( 'Right sidebar width (px)', 'blazing-sun' ) );
		$this->toggle( $wp_customize, 'bs_sidebar_sticky', __( 'Keep sidebars in view while scrolling (wide screens)', 'blazing-sun' ), false );
	}

	private function side( WP_Customize_Manager $wp_customize, string $side, string $label, string $width_label ): void {
		$this->toggle( $wp_customize, LayoutSettings::mod( $side, 'enabled' ), $label, true );

		$type_labels = array(
			'page'    => __( 'on pages', 'blazing-sun' ),
			'post'    => __( 'on posts', 'blazing-sun' ),
			'archive' => __( 'on the blog, categories and other post lists', 'blazing-sun' ),
			'search'  => __( 'on search results', 'blazing-sun' ),
			'404'     => __( 'on the "page not found" page', 'blazing-sun' ),
			'shop'    => __( 'on shop pages (not the cart, checkout or account)', 'blazing-sun' ),
		);
		foreach ( LayoutRules::TYPES as $type ) {
			$id = LayoutSettings::mod( $side, 'on_' . $type );
			$wp_customize->add_setting(
				$id,
				array(
					'default'           => LayoutSettings::default_on( $side, $type ),
					'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				),
			);
			$wp_customize->add_control(
				$id,
				array(
					'label'   => $type_labels[ $type ],
					'section' => self::SECTION,
					'type'    => 'checkbox',
				),
			);
		}

		$id = LayoutSettings::mod( $side, 'width' );
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => LayoutSettings::DEFAULT_WIDTH,
				'sanitize_callback' => static fn( mixed $value ): int => LayoutRules::clamp_width( absint( $value ) ),
			),
		);
		$wp_customize->add_control(
			new RangeControl(
				$wp_customize,
				$id,
				array(
					'label'       => $width_label,
					'section'     => self::SECTION,
					'input_attrs' => array(
						'min'  => LayoutRules::MIN_WIDTH,
						'max'  => LayoutRules::MAX_WIDTH,
						'step' => 10,
					),
				),
			),
		);
	}

	private function toggle( WP_Customize_Manager $wp_customize, string $id, string $label, bool $default_value ): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
			),
		);
		$wp_customize->add_control(
			new ToggleSwitchControl(
				$wp_customize,
				$id,
				array(
					'label'   => $label,
					'section' => self::SECTION,
				),
			),
		);
	}
}
