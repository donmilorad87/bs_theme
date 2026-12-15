<?php
/**
 * MenuCssBuilder — top-level and sub-menu typography, borders, hover transitions.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CheckboxStylePropsResolver;
use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class MenuCssBuilder implements CssFragmentBuilder {

	public function __construct(
		private readonly ThemeModReader $reader,
		private readonly CheckboxStylePropsResolver $resolver,
	) {}

	public function render(): string {
		$top_size = $this->reader->int( 'bs_menu_top_font_size', 14 );
		$top_ml   = $this->reader->int( 'bs_menu_top_margin_left', 10 );
		$top_mr   = $this->reader->int( 'bs_menu_top_margin_right', 10 );
		$top_mt   = $this->reader->int( 'bs_menu_top_margin_top', 0 );
		$top      = $this->resolver->resolve(
			$this->reader->bool( 'bs_menu_top_bold', false ),
			$this->reader->bool( 'bs_menu_top_italic', false ),
			$this->reader->bool( 'bs_menu_top_uppercase', true ),
		);

		$sub_size = $this->reader->int( 'bs_menu_sub_font_size', 13 );
		$sub_ml   = $this->reader->int( 'bs_menu_sub_margin_left', 0 );
		$sub_mr   = $this->reader->int( 'bs_menu_sub_margin_right', 0 );
		$sub_mt   = $this->reader->int( 'bs_menu_sub_margin_top', 0 );
		$sub_bw   = $this->reader->int( 'bs_menu_sub_border_width', 1 );
		$sub_bs   = $this->reader->string( 'bs_menu_sub_border_style', 'solid' );
		$sub      = $this->resolver->resolve(
			$this->reader->bool( 'bs_menu_sub_bold', false ),
			$this->reader->bool( 'bs_menu_sub_italic', false ),
			$this->reader->bool( 'bs_menu_sub_uppercase', true ),
		);

		return "\n.bs-nav .menu > li > a {\n    font-size:{$top_size}px;\n    color:var(--bs-menu-top-color);\n    {$top}\n    margin:{$top_mt}px {$top_mr}px 0 {$top_ml}px;\n    border-bottom:3px solid transparent;\n    transition:border-color 0.2s ease, color 0.2s ease;\n}\n.bs-nav .menu > li > a:hover,\n.bs-nav .menu > li.current-menu-item > a,\n.bs-nav .menu > li.current-menu-ancestor > a {\n    border-bottom-color:var(--bs-menu-active-underline-color);\n}\n.bs-nav .menu > li > .sub-menu {\n    background:var(--bs-menu-sub-bg-color);\n    border:{$sub_bw}px {$sub_bs} var(--bs-menu-sub-border-color);\n    box-shadow:0 2px 8px rgba(0,0,0,0.08);\n}\n.bs-nav .sub-menu li a {\n    font-size:{$sub_size}px;\n    color:var(--bs-menu-sub-color);\n    {$sub}\n    margin:{$sub_mt}px {$sub_mr}px 0 {$sub_ml}px;\n    border-bottom:{$sub_bw}px {$sub_bs} var(--bs-menu-sub-border-color);\n    transition:background 0.2s ease;\n}\n.bs-nav .sub-menu li:last-child a {\n    border-bottom:none;\n}\n.bs-nav .sub-menu li a:hover {\n    background:var(--bs-menu-sub-hover-bg-color);\n}\n.bs-nav .sub-menu .sub-menu {\n    background:var(--bs-menu-sub-bg-color);\n    border:{$sub_bw}px {$sub_bs} var(--bs-menu-sub-border-color);\n    box-shadow:0 2px 8px rgba(0,0,0,0.08);\n}\n";
	}
}
