<?php
/**
 * BackToTopCssBuilder — border width/radius + optional hide rule.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class BackToTopCssBuilder implements CssFragmentBuilder {

	private const MAX_BORDER_WIDTH  = 10;
	private const MAX_BORDER_RADIUS = 100;

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$enabled       = $this->reader->bool( 'bs_back_to_top_enabled', true );
		$border_width  = max( 0, min( self::MAX_BORDER_WIDTH, $this->reader->int( 'bs_back_to_top_border_width', 1 ) ) );
		$border_radius = max( 0, min( self::MAX_BORDER_RADIUS, $this->reader->int( 'bs_back_to_top_border_radius', 8 ) ) );

		$css = "\n.bs-btt {\n    --bs-btt-border-width:{$border_width}px;\n    --bs-btt-border-radius:{$border_radius}px;\n}\n";

		if ( ! $enabled ) {
			$css .= ".bs-btt { display:none !important; }\n";
		}

		return $css;
	}
}
