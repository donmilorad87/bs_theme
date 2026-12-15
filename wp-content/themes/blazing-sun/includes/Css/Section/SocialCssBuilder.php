<?php
/**
 * SocialCssBuilder — social icon sizing.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class SocialCssBuilder implements CssFragmentBuilder {

	private const MIN = 12;
	private const MAX = 128;

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$w = max( self::MIN, min( self::MAX, $this->reader->int( 'bs_social_icon_width', 36 ) ) );
		$h = max( self::MIN, min( self::MAX, $this->reader->int( 'bs_social_icon_height', 36 ) ) );

		return "\n.bs-si a:not(.customize-unpreviewable),\n.bs-si .bs-si-sh {\n    width:{$w}px;\n    height:{$h}px;\n    transition:opacity 0.2s;\n}\n.bs-si .bs-si-sh {\n    background:var(--bs-social-bg-color);\n}\n.bs-si a:not(.customize-unpreviewable):hover,\n.bs-si .bs-si-sh:hover {\n    opacity:0.8;\n}\n.bs-si a img,\n.bs-si a svg,\n.bs-si .bs-si-sh svg {\n    width:{$w}px;\n    height:{$h}px;\n}\n";
	}
}
