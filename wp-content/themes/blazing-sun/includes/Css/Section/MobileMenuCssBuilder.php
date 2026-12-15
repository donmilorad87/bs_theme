<?php
/**
 * MobileMenuCssBuilder — mobile drawer menu border + shadow.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class MobileMenuCssBuilder implements CssFragmentBuilder {

	private const MAX_BORDER = 10;

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$bw = max( 0, min( self::MAX_BORDER, $this->reader->int( 'bs_mobile_menu_border_width', 1 ) ) );

		return "\n@media screen and (max-width: 768px) {\n    .bs-nav .menu {\n        background:var(--bs-mobile-menu-bg-color);\n        border:{$bw}px solid var(--bs-mobile-menu-border-color);\n        box-shadow:0 4px 12px rgba(0,0,0,0.1);\n    }\n    .bs-nav-tg {\n        border:{$bw}px solid var(--bs-mobile-menu-border-color);\n    }\n}\n";
	}
}
