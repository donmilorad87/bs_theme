<?php
/**
 * ControlFactory — reusable Customizer control registrars.
 *
 * Every section class uses this to add the common control shapes
 * (light/dark color pair, range, style-checkbox trio, transform select)
 * without touching WP_Customize_Manager helpers at the call site.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

use BlazingSun\Customizer\Controls\RangeControl;
use BlazingSun\Customizer\Support\ColorModeResolver;
use BlazingSun\Customizer\Support\Sanitizer;
use WP_Customize_Color_Control;
use WP_Customize_Manager;

final class ControlFactory {

	public function __construct(
		private readonly ColorModeResolver $color_mode,
		private readonly Sanitizer $sanitizer,
	) {}

	/**
	 * Light + dark color control pair with mode-aware visibility.
	 */
	public function color_pair(
		WP_Customize_Manager $wp_customize,
		string $id,
		string $label,
		string $section,
		string $light_default,
		string $dark_default
	): void {
		$localized_label = $this->localize_label( $label );

		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $light_default,
				'sanitize_callback' => 'sanitize_hex_color',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new WP_Customize_Color_Control(
				$wp_customize,
				$id,
				array(
					/* translators: %s: color setting label (e.g. "Primary"). */
					'label'           => sprintf( __( '%s (Light)', 'blazing-sun' ), $localized_label ),
					'section'         => $section,
					'active_callback' => array( $this->color_mode, 'should_show_light' ),
				),
			),
		);

		$wp_customize->add_setting(
			$id . '_dark',
			array(
				'default'           => $dark_default,
				'sanitize_callback' => 'sanitize_hex_color',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new WP_Customize_Color_Control(
				$wp_customize,
				$id . '_dark',
				array(
					/* translators: %s: color setting label (e.g. "Primary"). */
					'label'           => sprintf( __( '%s (Dark)', 'blazing-sun' ), $localized_label ),
					'section'         => $section,
					'active_callback' => array( $this->color_mode, 'should_show_dark' ),
				),
			),
		);
	}

	/**
	 * Translate a raw English label via the `blazing-sun` text domain.
	 *
	 * Section classes pass bare English strings like "Border Color" so the
	 * same label can be reused across sections. We look the label up in
	 * `CustomizerLabels::map()` — a table of literal `__()` calls with
	 * static msgids so gettext extractors and PHPCS can both see them. If
	 * the label is not mapped, the original English is returned unchanged.
	 */
	private function localize_label( string $label ): string {
		if ( '' === $label ) {
			return $label;
		}
		$map = Support\CustomizerLabels::map();
		return $map[ $label ] ?? $label;
	}

	public function range(
		WP_Customize_Manager $wp_customize,
		string $id,
		string $label,
		string $section,
		int $default_value,
		int $min,
		int $max
	): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
				'sanitize_callback' => 'absint',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			new RangeControl(
				$wp_customize,
				$id,
				array(
					'label'       => $this->localize_label( $label ),
					'section'     => $section,
					'input_attrs' => array(
						'min'  => $min,
						'max'  => $max,
						'step' => 1,
					),
				),
			),
		);
	}

	/**
	 * Bold + italic + uppercase checkbox trio sharing a single prefix.
	 */
	public function style_checkboxes(
		WP_Customize_Manager $wp_customize,
		string $prefix,
		string $label,
		string $section,
		bool $bold_default,
		bool $italic_default,
		bool $uppercase_default
	): void {
		$localized = $this->localize_label( $label );

		/* translators: %s: typography target label (e.g. "Headings"). */
		$bold_label = sprintf( __( '%s Bold', 'blazing-sun' ), $localized );
		/* translators: %s: typography target label (e.g. "Headings"). */
		$italic_label = sprintf( __( '%s Italic', 'blazing-sun' ), $localized );
		/* translators: %s: typography target label (e.g. "Headings"). */
		$uppercase_label = sprintf( __( '%s Uppercase', 'blazing-sun' ), $localized );

		/* The sub-checkboxes receive already-localized labels; guard against
			re-translating by passing them through add_control directly. */
		$this->raw_checkbox( $wp_customize, $prefix . '_bold', $bold_label, $section, $bold_default );
		$this->raw_checkbox( $wp_customize, $prefix . '_italic', $italic_label, $section, $italic_default );
		$this->raw_checkbox( $wp_customize, $prefix . '_uppercase', $uppercase_label, $section, $uppercase_default );
	}

	private function raw_checkbox(
		WP_Customize_Manager $wp_customize,
		string $id,
		string $label,
		string $section,
		bool $default_value
	): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			$id,
			array(
				'label'   => $label,
				'section' => $section,
				'type'    => 'checkbox',
			),
		);
	}

	public function checkbox(
		WP_Customize_Manager $wp_customize,
		string $id,
		string $label,
		string $section,
		bool $default_value
	): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
				'sanitize_callback' => array( $this->sanitizer, 'checkbox' ),
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			$id,
			array(
				'label'   => $this->localize_label( $label ),
				'section' => $section,
				'type'    => 'checkbox',
			),
		);
	}

	public function transform_select(
		WP_Customize_Manager $wp_customize,
		string $id,
		string $label,
		string $section,
		string $default_value
	): void {
		$wp_customize->add_setting(
			$id,
			array(
				'default'           => $default_value,
				'sanitize_callback' => 'sanitize_text_field',
				'transport'         => 'postMessage',
			),
		);
		$wp_customize->add_control(
			$id,
			array(
				'label'   => $this->localize_label( $label ),
				'section' => $section,
				'type'    => 'select',
				'choices' => array(
					'none'       => __( 'None', 'blazing-sun' ),
					'uppercase'  => __( 'Uppercase', 'blazing-sun' ),
					'lowercase'  => __( 'Lowercase', 'blazing-sun' ),
					'capitalize' => __( 'Capitalize', 'blazing-sun' ),
				),
			),
		);
	}
}
