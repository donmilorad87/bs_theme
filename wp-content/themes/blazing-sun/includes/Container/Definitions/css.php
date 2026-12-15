<?php
/**
 * CSS layer container definitions.
 *
 * Wires the DynamicCssService: ordered iterable of CssFragmentBuilder
 * implementations + the transient-backed cache. Order matches the legacy
 * `DynamicCss::build()` concatenation order so cached output is byte-identical.
 *
 * @package BlazingSun\Container\Definitions
 */

declare(strict_types=1);

use BlazingSun\Css\DynamicCssService;
use BlazingSun\Css\Section\AuthCssBuilder;
use BlazingSun\Css\Section\BackToTopCssBuilder;
use BlazingSun\Css\Section\BreadcrumbCssBuilder;
use BlazingSun\Css\Section\ContainerCssBuilder;
use BlazingSun\Css\Section\FontCssBuilder;
use BlazingSun\Css\Section\FooterCssBuilder;
use BlazingSun\Css\Section\FormCssBuilder;
use BlazingSun\Css\Section\HeaderCssBuilder;
use BlazingSun\Css\Section\LayoutCssBuilder;
use BlazingSun\Css\Section\MenuCssBuilder;
use BlazingSun\Css\Section\MobileMenuCssBuilder;
use BlazingSun\Css\Section\ScrollbarCssBuilder;
use BlazingSun\Css\Section\SocialCssBuilder;
use BlazingSun\Css\Section\TopbarCssBuilder;
use BlazingSun\Css\Section\TypographyCssBuilder;
use BlazingSun\Css\Section\VariablesCssBuilder;
use BlazingSun\Css\ThemePalette;

use function DI\autowire;
use function DI\get;

return array(
	'css.builders'           => array(
		get( VariablesCssBuilder::class ),
		get( ThemePalette::class ),
		get( ContainerCssBuilder::class ),
		get( LayoutCssBuilder::class ),
		get( TopbarCssBuilder::class ),
		get( HeaderCssBuilder::class ),
		get( MenuCssBuilder::class ),
		get( MobileMenuCssBuilder::class ),
		get( BreadcrumbCssBuilder::class ),
		get( TypographyCssBuilder::class ),
		get( FormCssBuilder::class ),
		get( SocialCssBuilder::class ),
		get( FooterCssBuilder::class ),
		get( BackToTopCssBuilder::class ),
		get( ScrollbarCssBuilder::class ),
		get( AuthCssBuilder::class ),
		get( FontCssBuilder::class ),
	),

	DynamicCssService::class => autowire()
		->constructorParameter( 'builders', get( 'css.builders' ) ),
);
