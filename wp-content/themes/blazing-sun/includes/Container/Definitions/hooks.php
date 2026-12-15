<?php
/**
 * Hook subscriber registry.
 *
 * Lists every class that implements HookSubscriberInterface, in the order
 * they should be bound. The HookRegistry resolves each entry from the
 * container and walks its `get_subscribed_hooks()` map.
 *
 * As god classes are decomposed, each new HookSubscriberInterface impl
 * is added to the `hook.subscribers` list below.
 *
 * @package BlazingSun\Container\Definitions
 */

declare(strict_types=1);

use BlazingSun\Customizer\CustomizerSubscriber;
use BlazingSun\Customizer\DynamicCssSubscriber;
use BlazingSun\Email\EmailTemplateSubscriber;
use BlazingSun\Gdpr\GdprSubscriber;
use BlazingSun\Profile\ProfileSubscriber;
use BlazingSun\Hooks\HookRegistry;
use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Theme\Admin\AdminMenuSubscriber;
use BlazingSun\Theme\Asset\AssetEnqueueSubscriber;
use BlazingSun\Theme\Asset\ModuleScriptTagFilter;
use BlazingSun\Theme\Auth\InactiveAccountSubscriber;
use BlazingSun\Theme\Auth\SubscriberVisibilitySubscriber;
use BlazingSun\Theme\Avatar\AvatarOverrideSubscriber;
use BlazingSun\Theme\Block\BlockSubscriber;
use BlazingSun\Theme\Blog\BlogControlSubscriber;
use BlazingSun\Theme\Content\TranslationPatternSubscriber;
use BlazingSun\Theme\Language\LanguageRoutingSubscriber;
use BlazingSun\Theme\Menu\MenuClassesSubscriber;
use BlazingSun\Theme\Post\PostCustomAssetsSubscriber;
use BlazingSun\Cdn\CdnSubscriber;
use BlazingSun\Search\SearchSubscriber;
use BlazingSun\Sidebar\SidebarSubscriber;
use BlazingSun\Optimization\StaticCacheSubscriber;
use BlazingSun\Security\LoginGateSubscriber;
use BlazingSun\Theme\Seo\SiteLogoSyncSubscriber;
use BlazingSun\Theme\Setup\ThemeSetupSubscriber;
use BlazingSun\Theme\Upload\SvgUploadFilter;
use BlazingSun\Theme\Widget\WidgetSubscriber;

use function DI\autowire;
use function DI\get;

return array(
	'hook.subscribers'  => array(
		get( LoginGateSubscriber::class ),
		get( DynamicCssSubscriber::class ),
		get( CustomizerSubscriber::class ),
		get( BlogControlSubscriber::class ),
		get( MenuClassesSubscriber::class ),
		get( AvatarOverrideSubscriber::class ),
		get( SubscriberVisibilitySubscriber::class ),
		get( InactiveAccountSubscriber::class ),
		get( ModuleScriptTagFilter::class ),
		get( SvgUploadFilter::class ),
		get( ThemeSetupSubscriber::class ),
		get( SiteLogoSyncSubscriber::class ),
		get( TranslationPatternSubscriber::class ),
		get( WidgetSubscriber::class ),
		get( AssetEnqueueSubscriber::class ),
		get( BlockSubscriber::class ),
		get( AdminMenuSubscriber::class ),
		get( LanguageRoutingSubscriber::class ),
		get( PostCustomAssetsSubscriber::class ),
		get( CdnSubscriber::class ),
		get( StaticCacheSubscriber::class ),
		get( GdprSubscriber::class ),
		get( ProfileSubscriber::class ),
		get( EmailTemplateSubscriber::class ),
		get( SearchSubscriber::class ),
		get( SidebarSubscriber::class ),
	),

	HookRegistry::class => autowire()
		->constructorParameter(
			'subscribers',
			get( 'hook.subscribers' ),
		),
);
