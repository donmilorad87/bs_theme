<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\TranslationControl;
use WP_Customize_Manager;
use WP_Customize_Media_Control;

final class HomepageSection extends AbstractSection {

	private const HERO_IMAGE_COUNT = 4;

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section = 'bs_page_homepage_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Homepage', 'blazing-sun' ),
				'panel'    => 'bs_pages_panel',
				'priority' => 10,
			),
		);

		$this->translatable_text( $wp_customize, 'bs_hero_title', __( 'Hero Title', 'blazing-sun' ), $section );
		$this->translatable_textarea( $wp_customize, 'bs_hero_description', __( 'Hero Description', 'blazing-sun' ), $section );

		for ( $i = 1; $i <= self::HERO_IMAGE_COUNT; $i++ ) {
			$this->hero_image( $wp_customize, $i, $section );
		}

		$this->translatable_text( $wp_customize, 'bs_section2_title', __( 'Second Title', 'blazing-sun' ), $section );
		$this->translatable_textarea( $wp_customize, 'bs_section2_description', __( 'Second Description', 'blazing-sun' ), $section );
	}

	private function hero_image( WP_Customize_Manager $wp_customize, int $index, string $section ): void {
		/* translators: %d: 1-based image index. */
		$image_label = sprintf( __( 'Image %d', 'blazing-sun' ), $index );
		/* translators: %d: 1-based image index. */
		$alt_label = sprintf( __( 'Image %d Alt Text', 'blazing-sun' ), $index );
		/* translators: %d: 1-based image index. */
		$title_label = sprintf( __( 'Image %d Title', 'blazing-sun' ), $index );
		/* translators: %d: 1-based image index. */
		$url_label = sprintf( __( 'Image %d URL', 'blazing-sun' ), $index );

		$wp_customize->add_setting(
			'bs_hero_image_' . $index,
			array(
				'default'           => 0,
				'sanitize_callback' => 'absint',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new WP_Customize_Media_Control(
				$wp_customize,
				'bs_hero_image_' . $index,
				array(
					'label'     => $image_label,
					'section'   => $section,
					'mime_type' => 'image',
				),
			),
		);

		$this->translatable_text( $wp_customize, 'bs_hero_image_' . $index . '_alt', $alt_label, $section );
		$this->translatable_text( $wp_customize, 'bs_hero_image_' . $index . '_title', $title_label, $section );

		$wp_customize->add_setting(
			'bs_hero_image_' . $index . '_url',
			array(
				'default'           => '',
				'sanitize_callback' => 'esc_url_raw',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			'bs_hero_image_' . $index . '_url',
			array(
				'label'   => $url_label,
				'section' => $section,
				'type'    => 'url',
			),
		);
	}

	private function translatable_text( WP_Customize_Manager $wp_customize, string $id, string $label, string $section ): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new TranslationControl(
				$wp_customize,
				$id,
				array(
					'label'   => $label,
					'section' => $section,
				),
			),
		);
	}

	private function translatable_textarea( WP_Customize_Manager $wp_customize, string $id, string $label, string $section ): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => '',
				'sanitize_callback' => 'sanitize_textarea_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new TranslationControl(
				$wp_customize,
				$id,
				array(
					'label'      => $label,
					'section'    => $section,
					'input_type' => 'textarea',
				),
			),
		);
	}
}
