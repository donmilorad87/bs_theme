<?php
/**
 * FontCssBuilder — Google Fonts @font-face rules + body font-family.
 *
 * Skipped entirely when fonts are disabled or missing family/face CSS.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class FontCssBuilder implements CssFragmentBuilder {

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		if ( ! $this->reader->bool( 'bs_font_enabled', false ) ) {
			return '';
		}

		$face_css = $this->reader->string( 'bs_font_face_css', '' );
		$family   = $this->reader->string( 'bs_font_family', '' );

		if ( '' === $face_css || '' === $family ) {
			return '';
		}

		$safe_family = esc_attr( $family );

		return "\n{$face_css}\nbody, button, input, select, textarea {\n    font-family:'{$safe_family}', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;\n}\n";
	}
}
