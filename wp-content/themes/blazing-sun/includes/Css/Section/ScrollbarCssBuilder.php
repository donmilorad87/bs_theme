<?php
/**
 * ScrollbarCssBuilder — emits the --bs-scroll-width / --bs-scroll-radius
 * custom properties consumed by ::-webkit-scrollbar rules in _base.scss.
 *
 * Color values live in the ColorVariableMap; these two are numeric and
 * live here so the same `:root` block doesn't need to mix types.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class ScrollbarCssBuilder implements CssFragmentBuilder {

	private const MAX_WIDTH  = 30;
	private const MAX_RADIUS = 20;

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$width  = max( 4, min( self::MAX_WIDTH, $this->reader->int( 'bs_scroll_width', 10 ) ) );
		$radius = max( 0, min( self::MAX_RADIUS, $this->reader->int( 'bs_scroll_radius', 6 ) ) );

		return "\n:root {\n    --bs-scroll-width:{$width}px;\n    --bs-scroll-radius:{$radius}px;\n}\n";
	}
}
