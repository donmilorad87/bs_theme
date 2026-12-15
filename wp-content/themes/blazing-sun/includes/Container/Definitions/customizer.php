<?php
/**
 * Customizer layer container definitions.
 *
 * Wires CustomizerService with its ordered iterable of CustomizerSection
 * implementations. Order matches the legacy ThemeCustomizer::register()
 * call chain so the panel / section priority sequence in the admin UI is
 * preserved.
 *
 * @package BlazingSun\Container\Definitions
 */

declare(strict_types=1);

use BlazingSun\Customizer\CustomizerService;
use BlazingSun\Customizer\Section\BackToTopSection;
use BlazingSun\Customizer\Section\BodySection;
use BlazingSun\Customizer\Section\BreadcrumbSection;
use BlazingSun\Customizer\Section\EmailTemplateSection;
use BlazingSun\Customizer\Section\FooterSection;
use BlazingSun\Customizer\Section\FormSection;
use BlazingSun\Customizer\Section\HeaderSection;
use BlazingSun\Customizer\Section\LanguageMenusPanelSection;
use BlazingSun\Customizer\Section\MenuSubSection;
use BlazingSun\Customizer\Section\MenuTopSection;
use BlazingSun\Customizer\Section\MobileMenuSection;
use BlazingSun\Customizer\Section\PagesPanelSection;
use BlazingSun\Customizer\Section\SearchSection;
use BlazingSun\Customizer\Section\SocialSection;
use BlazingSun\Customizer\Section\SidebarSection;
use BlazingSun\Customizer\Section\ThemeSettingsSection;
use BlazingSun\Customizer\Section\TopbarSection;
use BlazingSun\Customizer\Section\TypographyPanelSection;

use function DI\autowire;
use function DI\get;

return array(
	'customizer.sections'    => array(
		get( ThemeSettingsSection::class ),
		get( SidebarSection::class ),
		get( SearchSection::class ),
		get( TopbarSection::class ),
		get( HeaderSection::class ),
		get( MenuTopSection::class ),
		get( MenuSubSection::class ),
		get( MobileMenuSection::class ),
		get( BreadcrumbSection::class ),
		get( BodySection::class ),
		get( FooterSection::class ),
		get( FormSection::class ),
		get( SocialSection::class ),
		get( BackToTopSection::class ),
		get( EmailTemplateSection::class ),
		get( TypographyPanelSection::class ),
		get( PagesPanelSection::class ),
		get( LanguageMenusPanelSection::class ),
	),

	CustomizerService::class => autowire()
		->constructorParameter( 'sections', get( 'customizer.sections' ) ),
);
