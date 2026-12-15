<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\Controls\TranslationControl;
use WP_Customize_Manager;

final class ContactSection extends AbstractSection {

	private const CONTACT_CONTENT_DEFAULT = 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Aliquam posuere ipsum nec velit mattis elementum. Cum sociis natoque penatibus et magnis dis parturient montes, nascetur ridiculus mus. Maecenas eu placerat metus, eget placerat libero.';

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section = 'bs_page_contact_section';

		$wp_customize->add_section(
			$section,
			array(
				'title'    => __( 'Contact', 'blazing-sun' ),
				'panel'    => 'bs_pages_panel',
				'priority' => 20,
			),
		);

		$this->text( $wp_customize, 'bs_contact_heading', 'Contact', __( 'Heading', 'blazing-sun' ), $section );
		$this->textarea( $wp_customize, 'bs_contact_content', self::CONTACT_CONTENT_DEFAULT, __( 'Content', 'blazing-sun' ), $section );
		$this->text( $wp_customize, 'bs_reach_us_title', 'REACH US', __( 'Reach Us Title', 'blazing-sun' ), $section );
		$this->text( $wp_customize, 'bs_contact_us_title', 'CONTACT US', __( 'Contact Us Title', 'blazing-sun' ), $section );
	}

	private function text( WP_Customize_Manager $wp_customize, string $id, string $default_value, string $label, string $section ): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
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

	private function textarea( WP_Customize_Manager $wp_customize, string $id, string $default_value, string $label, string $section ): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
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
