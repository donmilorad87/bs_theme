<?php
/**
 * LayoutCssBuilder — page layout of the PHP templates and the sidebar widths.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;
use BlazingSun\Sidebar\LayoutRules;
use BlazingSun\Sidebar\LayoutSettings;

final class LayoutCssBuilder implements CssFragmentBuilder {

	private const MIN_WIDTH = 800;
	private const MAX_WIDTH = 1920;

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$max_width = max( self::MIN_WIDTH, min( self::MAX_WIDTH, $this->reader->int( 'bs_container_max_width', 1200 ) ) );
		$left      = LayoutRules::clamp_width( $this->reader->int( LayoutSettings::mod( 'left', 'width' ), LayoutSettings::DEFAULT_WIDTH ) );
		$right     = LayoutRules::clamp_width( $this->reader->int( LayoutSettings::mod( 'right', 'width' ), LayoutSettings::DEFAULT_WIDTH ) );

		// PHP templates: full width without sidebars (their parts bring their own containers), container width with them.
		return "\n:root {\n    --bs-sidebar-left-width:{$left}px;\n    --bs-sidebar-right-width:{$right}px;\n}\n"
			. ".bs-ly.bs-c {\n    max-width:none;\n    padding:0;\n}\n"
			. "body:not(.bs-layout-full) .bs-ly.bs-c:has(> .bs-sb) {\n    max-width:{$max_width}px;\n    margin-left:auto;\n    margin-right:auto;\n    padding:0 20px;\n}\n";
	}
}
