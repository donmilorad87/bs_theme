<?php
/**
 * TypographyCssBuilder — h1-h5 + paragraph + special-text rules.
 *
 * @package BlazingSun\Css\Section
 */

declare(strict_types=1);

namespace BlazingSun\Css\Section;

use BlazingSun\Css\CssFragmentBuilder;
use BlazingSun\Css\ThemeModReader;

final class TypographyCssBuilder implements CssFragmentBuilder {

	public function __construct( private readonly ThemeModReader $reader ) {}

	public function render(): string {
		$h1 = $this->heading( 'h1', 36, 'uppercase' );
		$h2 = $this->heading( 'h2', 30, 'uppercase' );
		$h3 = $this->heading( 'h3', 24, 'none' );
		$h4 = $this->heading( 'h4', 20, 'none' );
		$h5 = $this->heading( 'h5', 18, 'none' );

		$p_size          = $this->reader->int( 'bs_paragraph_font_size', 16 );
		$p_transform     = $this->reader->string( 'bs_paragraph_transform', 'none' );
		$p_fw            = $this->reader->bool( 'bs_paragraph_bold', false ) ? 'font-weight:700;' : 'font-weight:400;';
		$p_fs            = $this->reader->bool( 'bs_paragraph_italic', false ) ? 'font-style:italic;' : 'font-style:normal;';
		$p_line_height   = $this->reader->raw( 'bs_paragraph_line_height', 1.6 );
		$p_line_height   = is_numeric( $p_line_height ) ? (float) $p_line_height : 1.6;
		$p_margin_top    = max( 0, $this->reader->int( 'bs_paragraph_margin_top', 0 ) );
		$p_margin_right  = max( 0, $this->reader->int( 'bs_paragraph_margin_right', 0 ) );
		$p_margin_bottom = max( 0, $this->reader->int( 'bs_paragraph_margin_bottom', 16 ) );
		$p_margin_left   = max( 0, $this->reader->int( 'bs_paragraph_margin_left', 0 ) );

		$s_size      = $this->reader->int( 'bs_special_font_size', 16 );
		$s_transform = $this->reader->string( 'bs_special_transform', 'none' );
		$s_fw        = $this->reader->bool( 'bs_special_bold', true ) ? 'font-weight:700;' : 'font-weight:400;';
		$s_fs        = $this->reader->bool( 'bs_special_italic', false ) ? 'font-style:italic;' : 'font-style:normal;';

		return "\n/* H1 */\nh1, .entry-title, .page-title {\n    font-size:{$h1['size']}px;\n    color:var(--bs-h1-color);\n    {$h1['fw']}\n    {$h1['fs']}\n    text-transform:{$h1['transform']};\n    margin-bottom:16px;\n    line-height:1.2;\n}\n/* H2 */\nh2 {\n    font-size:{$h2['size']}px;\n    color:var(--bs-h2-color);\n    {$h2['fw']}\n    {$h2['fs']}\n    text-transform:{$h2['transform']};\n    margin-bottom:14px;\n    line-height:1.25;\n}\n/* H3 */\nh3, .bs-sec-t {\n    font-size:{$h3['size']}px;\n    color:var(--bs-h3-color);\n    {$h3['fw']}\n    {$h3['fs']}\n    text-transform:{$h3['transform']};\n    margin-bottom:12px;\n    line-height:1.3;\n}\n/* H4 */\nh4 {\n    font-size:{$h4['size']}px;\n    color:var(--bs-h4-color);\n    {$h4['fw']}\n    {$h4['fs']}\n    text-transform:{$h4['transform']};\n    margin-bottom:10px;\n    line-height:1.35;\n}\n/* H5 */\nh5 {\n    font-size:{$h5['size']}px;\n    color:var(--bs-h5-color);\n    {$h5['fw']}\n    {$h5['fs']}\n    text-transform:{$h5['transform']};\n    margin-bottom:8px;\n    line-height:1.4;\n}\n/* Paragraphs */\n.bs-p {\n    font-size:{$p_size}px;\n    color:var(--bs-paragraph-color);\n    {$p_fw}\n    {$p_fs}\n    text-transform:{$p_transform};\n    line-height:{$p_line_height};\n    margin-top:{$p_margin_top}px;\n    margin-right:{$p_margin_right}px;\n    margin-bottom:{$p_margin_bottom}px;\n    margin-left:{$p_margin_left}px;\n}\n/* Special text */\n.special-text,\n.bs-ru-co,\n.bs-ru-ad,\n.bs-ru-ph,\n.bs-ru-fx,\n.bs-ru-em {\n    font-size:{$s_size}px;\n    color:var(--bs-special-color);\n    {$s_fw}\n    {$s_fs}\n    text-transform:{$s_transform};\n    line-height:1.5;\n}\n";
	}

	/**
	 * @return array{size:int, fw:string, fs:string, transform:string}
	 */
	private function heading( string $prefix, int $default_size, string $default_transform ): array {
		return array(
			'size'      => $this->reader->int( "bs_{$prefix}_font_size", $default_size ),
			'fw'        => $this->reader->bool( "bs_{$prefix}_bold", true ) ? 'font-weight:700;' : 'font-weight:400;',
			'fs'        => $this->reader->bool( "bs_{$prefix}_italic", false ) ? 'font-style:italic;' : 'font-style:normal;',
			'transform' => $this->reader->string( "bs_{$prefix}_transform", $default_transform ),
		);
	}
}
