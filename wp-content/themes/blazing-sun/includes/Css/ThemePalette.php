<?php
/**
 * ThemePalette — offers the main Customizer colours as the theme.json colour palette.
 *
 * The Customizer stays the place where colours are set. This class hands the current
 * values to WordPress as the theme palette, so every block's colour picker and the Site
 * Editor show them as "Theme" colours. On the site each preset follows its `--bs-*`
 * variable, so a block that uses a theme colour also switches in dark mode and updates
 * in the Customizer's live preview.
 *
 * @package BlazingSun\Css
 */

declare(strict_types=1);

namespace BlazingSun\Css;

final class ThemePalette implements CssFragmentBuilder {

	public function __construct(
		private readonly ColorVariableMap $map,
		private readonly ThemeModReader $reader,
	) {}

	/**
	 * Palette slug → name shown in the colour picker, and the theme variable it follows.
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	public function entries(): array {
		return array(
			'bs-accent'       => array( __( 'Accent', 'blazing-sun' ), '--bs-topbar-bg-color' ),
			'bs-accent-hover' => array( __( 'Accent hover', 'blazing-sun' ), '--bs-form-submit-hover-color' ),
			'bs-on-accent'    => array( __( 'Text on accent', 'blazing-sun' ), '--bs-topbar-text1-color' ),
			'bs-heading'      => array( __( 'Heading', 'blazing-sun' ), '--bs-h1-color' ),
			'bs-body-text'    => array( __( 'Body text', 'blazing-sun' ), '--bs-paragraph-color' ),
			'bs-strong-text'  => array( __( 'Strong text', 'blazing-sun' ), '--bs-menu-top-color' ),
			'bs-muted-text'   => array( __( 'Muted text', 'blazing-sun' ), '--bs-breadcrumb-color' ),
			'bs-page'         => array( __( 'Page background', 'blazing-sun' ), '--bs-body-bg-color' ),
			'bs-surface'      => array( __( 'Surface', 'blazing-sun' ), '--bs-menu-sub-hover-bg-color' ),
			'bs-border'       => array( __( 'Border', 'blazing-sun' ), '--bs-header-border-color' ),
			'bs-footer'       => array( __( 'Footer background', 'blazing-sun' ), '--bs-footer-bg-color' ),
			'bs-footer-text'  => array( __( 'Footer text', 'blazing-sun' ), '--bs-footer-text-color' ),
		);
	}

	/**
	 * The palette in theme.json form, with the current light-mode Customizer values.
	 *
	 * @return array<int, array{slug:string,name:string,color:string}>
	 */
	public function colors(): array {
		$variables = $this->map->entries();
		$colors    = array();

		foreach ( $this->entries() as $slug => $entry ) {
			if ( ! isset( $variables[ $entry[1] ] ) ) {
				continue;
			}
			$config   = $variables[ $entry[1] ];
			$saved    = sanitize_hex_color( $this->reader->string( $config[0], $config[1] ) );
			$colors[] = array(
				'slug'  => $slug,
				'name'  => $entry[0],
				'color' => is_string( $saved ) && '' !== $saved ? $saved : $config[1],
			);
		}

		return $colors;
	}

	/**
	 * Make each preset follow its theme variable (light, dark and live preview).
	 */
	public function render(): string {
		$css = '';
		foreach ( $this->entries() as $slug => $entry ) {
			$css .= "    --wp--preset--color--{$slug}:var({$entry[1]});\n";
		}
		return "\n:root {\n{$css}}\n";
	}
}
