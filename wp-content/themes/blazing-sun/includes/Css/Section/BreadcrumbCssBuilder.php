<?php
/**
 * BreadcrumbCssBuilder — breadcrumb typography + active-item decoration.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class BreadcrumbCssBuilder implements CssFragmentBuilder {

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$size      = $this->reader->int( 'bs_breadcrumb_font_size', 14 );
		$transform = $this->reader->string( 'bs_breadcrumb_transform', 'none' );
		$bold      = $this->reader->bool( 'bs_breadcrumb_active_bold', true );
		$underline = $this->reader->bool( 'bs_breadcrumb_active_underline', false );

		$active_fw = $bold ? 'font-weight:700;' : 'font-weight:400;';
		$active_td = $underline ? 'text-decoration:underline;' : 'text-decoration:none;';

		return "\n.bs-bc a {\n    font-size:{$size}px;\n    color:var(--bs-breadcrumb-color);\n    text-transform:{$transform};\n    transition:color 0.2s;\n}\n.bs-bc a:hover {\n    color:var(--bs-breadcrumb-active-color);\n}\n.bs-bc .bs-bc-s {\n    margin:0 8px;\n    color:var(--bs-breadcrumb-color);\n    font-size:{$size}px;\n}\n.bs-bc .bs-bc-c {\n    font-size:{$size}px;\n    color:var(--bs-breadcrumb-active-color);\n    text-transform:{$transform};\n    {$active_fw}\n    {$active_td}\n}\n";
	}
}
