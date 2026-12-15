<?php
/**
 * HeaderCssBuilder — header logo sizing and margins.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class HeaderCssBuilder implements CssFragmentBuilder {

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$logo_h  = $this->reader->int( 'bs_header_logo_height', 60 );
		$logo_ml = $this->reader->int( 'bs_header_logo_margin_left', 0 );
		$logo_mr = $this->reader->int( 'bs_header_logo_margin_right', 0 );
		$logo_mt = $this->reader->int( 'bs_header_logo_margin_top', 10 );
		$logo_mb = $this->reader->int( 'bs_header_logo_margin_bottom', 10 );

		return "\n.bs-hd {\n    background-color:var(--bs-header-bg-color);\n    border-bottom:1px solid var(--bs-header-border-color);\n}\n.bs-hd-lg {\n    margin:{$logo_mt}px {$logo_mr}px {$logo_mb}px {$logo_ml}px;\n}\n.bs-hd-lg img {\n    height:{$logo_h}px;\n    width:auto;\n}\n.bs-hd-lg .site-title-text {\n    font-size:28px;\n    font-weight:700;\n    color:var(--bs-site-title-color);\n}\n";
	}
}
