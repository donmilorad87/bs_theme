<?php
/**
 * TopbarCssBuilder — topbar text / link sizing, margins, font-variant rules.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CheckboxStylePropsResolver;
use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class TopbarCssBuilder implements CssFragmentBuilder {

	public function __construct(
		private readonly ThemeModReader $reader,
		private readonly CheckboxStylePropsResolver $resolver,
	) {}

	public function render(): string {
		$t1_size = $this->reader->int( 'bs_topbar_text1_size', 14 );
		$t1_ml   = $this->reader->int( 'bs_topbar_text1_margin_left', 0 );
		$t1_mr   = $this->reader->int( 'bs_topbar_text1_margin_right', 10 );
		$t1_mt   = $this->reader->int( 'bs_topbar_text1_margin_top', 0 );
		$t1      = $this->resolver->resolve(
			$this->reader->bool( 'bs_topbar_text1_bold', true ),
			$this->reader->bool( 'bs_topbar_text1_italic', false ),
			$this->reader->bool( 'bs_topbar_text1_uppercase', false ),
		);

		$t2_size = $this->reader->int( 'bs_topbar_text2_size', 14 );
		$t2_ml   = $this->reader->int( 'bs_topbar_text2_margin_left', 0 );
		$t2_mr   = $this->reader->int( 'bs_topbar_text2_margin_right', 0 );
		$t2_mt   = $this->reader->int( 'bs_topbar_text2_margin_top', 0 );
		$t2      = $this->resolver->resolve(
			$this->reader->bool( 'bs_topbar_text2_bold', false ),
			$this->reader->bool( 'bs_topbar_text2_italic', false ),
			$this->reader->bool( 'bs_topbar_text2_uppercase', false ),
		);

		$link_size = $this->reader->int( 'bs_topbar_links_size', 14 );
		$link_ml   = $this->reader->int( 'bs_topbar_links_margin_left', 0 );
		$link_mr   = $this->reader->int( 'bs_topbar_links_margin_right', 0 );
		$link_mt   = $this->reader->int( 'bs_topbar_links_margin_top', 0 );
		$link      = $this->resolver->resolve(
			$this->reader->bool( 'bs_topbar_links_bold', true ),
			$this->reader->bool( 'bs_topbar_links_italic', false ),
			$this->reader->bool( 'bs_topbar_links_uppercase', true ),
		);

		return "\n.bs-tb {\n    background-color:var(--bs-topbar-bg-color);\n}\n.bs-tb-t1 {\n    font-size:{$t1_size}px;\n    color:var(--bs-topbar-text1-color);\n    {$t1}\n    margin:{$t1_mt}px {$t1_mr}px 0 {$t1_ml}px;\n}\n.bs-tb-t2 {\n    font-size:{$t2_size}px;\n    color:var(--bs-topbar-text2-color);\n    {$t2}\n    margin:{$t2_mt}px {$t2_mr}px 0 {$t2_ml}px;\n}\n.bs-tb-ph {\n    color:var(--bs-topbar-text2-color);\n}\n.bs-tb-ph:hover {\n    opacity:0.85;\n}\n.bs-tb-r .menu li a {\n    font-size:{$link_size}px;\n    color:var(--bs-topbar-links-color);\n    {$link}\n    margin:{$link_mt}px {$link_mr}px 0 {$link_ml}px;\n    transition:color 0.2s ease;\n}\n.bs-tb-r .menu li a:hover {\n    color:var(--bs-topbar-links-hover-color);\n}\n";
	}
}
