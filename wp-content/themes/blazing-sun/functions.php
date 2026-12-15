<?php
/**
 * Blazing Sun Theme - Functions and Definitions
 *
 * @package BlazingSun
 */


/* ── 1. Composer Autoloader (PSR-4 namespaces + PHPMailer, Firebase JWT) ─ */
$bs_autoloader = get_template_directory() . '/vendor/autoload.php';
if ( is_readable( $bs_autoloader ) ) {
	require_once $bs_autoloader;
}

/* ── 1b. PHP-DI container access + hook registry boot helpers ─ */
require_once get_template_directory() . '/includes/Container/container-functions.php';

/* Stored data from before the bs_ prefix is renamed once, before anything reads it. */
\BlazingSun\Theme\PrefixMigration::run();

/* The hook registry is invoked at after_setup_theme (priority 0) so any
 * theme/plugin can override container definitions earlier. Subscribers list
 * is empty in Phase 0 — this is wired in subsequent phases as god classes
 * are decomposed. */
add_action(
	'after_setup_theme',
	static function (): void {
		bs_boot_hook_subscribers();
	},
	0
);

use BlazingSun\Theme\ThemeSettings;
use BlazingSun\Cpt\ContactMessageCpt;
use BlazingSun\Cpt\ContactFormCpt;
use BlazingSun\Template\TemplateHooks;
use BlazingSun\Customizer\ThemeCustomizer;
use BlazingSun\Customizer\FontManager;
use BlazingSun\Multilang\TranslationService;
use BlazingSun\Multilang\LanguagePageManager;
use BlazingSun\Multilang\HreflangService;
use BlazingSun\Widgets\CompanyInfoWidget;
use BlazingSun\Widgets\ContactPointWidget;
use BlazingSun\Widgets\SocialIconsWidget;
use BlazingSun\Widgets\MenuWidget;
use BlazingSun\Widgets\WidgetLanguageFilter;
use BlazingSun\Admin\PageLanguageFilter;
use BlazingSun\Admin\PostLanguageFilter;
use BlazingSun\Admin\MenuLanguageFilter;
use BlazingSun\RestApi\AuthRestController;
use BlazingSun\RestApi\GlobalThrottle;
use BlazingSun\RestApi\Endpoints\ResolveTranslation;
use BlazingSun\RestApi\Endpoints\GetTranslations;
use BlazingSun\RestApi\Endpoints\FontDownload;
use BlazingSun\RestApi\Endpoints\BlogQuery;
use BlazingSun\RestApi\Endpoints\SearchQuery;
use BlazingSun\Blocks\PageAccessControl;
use BlazingSun\Seo\SeoMeta;
use BlazingSun\Seo\SeoService;
use BlazingSun\Seo\SeoSettings;
use BlazingSun\Seo\RedirectManager;
use BlazingSun\Seo\SitemapRewrite;
use BlazingSun\Seo\SitemapPages;
use BlazingSun\Seo\LlmsTxt;
use BlazingSun\Seo\RobotsTxt;
use BlazingSun\Optimization\AssetOptimizer;
use BlazingSun\Optimization\ImageAutoConverter;

/* ── 2. Asset Version Helper ────────────────────────────────────────── */

/**
 * Get a cached filemtime-based version string for an asset path.
 *
 * @param string $path Absolute filesystem path to the asset.
 * @return string Version string (filemtime or '1.0.0' fallback).
 */
function bs_get_asset_version( $path ) {
	static $versions = array();

	assert( is_string( $path ), 'Asset path must be a string' );

	if ( isset( $versions[ $path ] ) ) {
		return $versions[ $path ];
	}

	$version           = is_readable( $path ) ? (string) filemtime( $path ) : '1.0.0';
	$versions[ $path ] = $version;

	assert( is_string( $version ), 'Version must be a string' );

	return $version;
}

/* ── 3. Boot Converted Procedural Classes ───────────────────────────── */
BlazingSun\Customizer\CustomizerSetup::boot();
BlazingSun\Customizer\DynamicCss::boot();
PageAccessControl::boot();
SeoMeta::boot();
RedirectManager::boot();
SitemapRewrite::boot();
SitemapPages::boot();
LlmsTxt::boot();
RobotsTxt::boot();
AssetOptimizer::boot();
ImageAutoConverter::boot();

/* ── 4. Theme Bootstrap ──────────────────────────────────────────── */
/*
 * All logic from the legacy BlazingSun_Theme god class has been carved
 * into dedicated HookSubscriberInterface classes under BlazingSun\Theme\*.
 * Hook registration is driven by the DI container (bs_container()) and
 * the HookRegistry; see includes/Container/Definitions/hooks.php.
 */

/* ── 5. Global Wrapper Function Files (includes/, cannot be autoloaded) ─── */
require get_template_directory() . '/includes/Template/functions-template-tags.php';
require get_template_directory() . '/includes/Template/functions-template.php';
require get_template_directory() . '/includes/Template/functions-header.php';
require get_template_directory() . '/includes/Template/functions-footer.php';
require get_template_directory() . '/includes/Template/functions-homepage.php';
require get_template_directory() . '/includes/Template/functions-contact.php';
require get_template_directory() . '/includes/Template/functions-language.php';
require get_template_directory() . '/includes/Template/functions-blog.php';
require get_template_directory() . '/includes/Template/functions-auth-forms.php';
require get_template_directory() . '/includes/Multilang/functions-multilang.php';
require get_template_directory() . '/includes/Seo/functions-seo.php';

/* ── 6. Instantiate Theme + Singleton Components ────────────────────── */

/* Template hooks singleton */
TemplateHooks::instance();

/* SEO service singleton */
SeoService::instance();

/* ── Cache layer (APCu + Redis tiered, REST cache middleware) ───────── */
\BlazingSun\RestApi\CacheMiddleware::register();
\BlazingSun\Cache\InvalidationService::instance()->register();
if ( is_admin() ) {
	\BlazingSun\Cache\Admin\CacheAjaxController::register();
	\BlazingSun\Cdn\Admin\CdnAjaxController::register();
}

/*
 * Customizer registration.
 * The constructor only hooks customize_register which fires solely in the
 * Customizer context (admin frame AND preview iframe).  Removing the
 * is_admin() guard ensures panels also register in the preview iframe,
 * preventing WordPress core JS from deactivating them when it syncs
 * active-state data from the preview.
 */
new ThemeCustomizer();

/* Font manager — downloads Google Fonts on customizer save */
$bs_font_manager = new FontManager();
assert( $bs_font_manager instanceof FontManager, 'Font manager must be instantiated' );
$bs_font_manager->init();

/* Language filter widget */
new WidgetLanguageFilter();

/* Language filter tabs on Pages list screen */
new PageLanguageFilter();

/* Language filter tabs on Posts list screen */
new PostLanguageFilter();

/* Language filter tabs on Manage Locations screen */
new MenuLanguageFilter();

/* Hreflang tags */
$bs_hreflang = new HreflangService();
$bs_hreflang->init();

/* ── 7. Admin Initialization ────────────────────────────────────────── */

/* Auto-migrate existing pages and duplicate for seeded languages on first admin load */
add_action(
	'admin_init',
	function () {
		$mgr     = bs_get_language_manager();
		$default = $mgr->get_default();

		if ( null === $default ) {
			return;
		}

		/* Step 1: Assign default language to pages that have no bs_language meta */
		if ( ! get_option( 'bs_language_migration_done' ) ) {
			BlazingSun\Multilang\LanguagePageManager::migrate_existing_pages( $default['iso2'] );
		}

		/* Step 1b: Rename homepage slugs to iso2 codes (e.g. "homepage" → "en") */
		if ( ! get_option( 'bs_homepage_slug_migration_done' ) ) {
			LanguagePageManager::migrate_homepage_slugs();
		}

		/* Step 2: Duplicate pages for non-default languages that have zero pages */
		$languages = $mgr->get_enabled();
		$page_mgr  = new LanguagePageManager();
		$max_langs = 50;
		$count     = 0;

		foreach ( $languages as $lang ) {
			if ( $count >= $max_langs ) {
				break;
			}
			$count++;

			if ( $lang['iso2'] === $default['iso2'] ) {
				continue;
			}

			$option_key = 'bs_pages_duplicated_' . $lang['iso2'];

			if ( get_option( $option_key ) ) {
				continue;
			}

			$existing = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'posts_per_page' => 1,
					'meta_key'       => 'bs_language',
					'meta_value'     => $lang['iso2'],
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);

			if ( empty( $existing ) ) {
				$page_mgr->duplicate_pages_for_language( $lang['iso2'], $default['iso2'] );
			}

			update_option( $option_key, true );
		}

		/* Step 3: Clone shared widget instances for languages that still share them */
		$widget_count = 0;

		foreach ( $languages as $lang ) {
			if ( $widget_count >= $max_langs ) {
				break;
			}
			$widget_count++;

			if ( $lang['iso2'] === $default['iso2'] ) {
				continue;
			}

			if ( get_option( 'bs_widgets_cloned_' . $lang['iso2'] ) ) {
				continue;
			}

			LanguagePageManager::migrate_shared_widgets( $lang['iso2'], $default['iso2'] );
		}
	},
	20
);

/* Migrate email/JWT settings from Customizer to options (one-time) */
add_action(
	'admin_init',
	function () {
		$settings = new ThemeSettings();
		$settings->maybe_migrate_email_jwt_to_options();
	},
	10
);

/* Migrate email template option to theme_mods (one-time) */
add_action(
	'admin_init',
	function () {
		$settings = new ThemeSettings();
		$settings->maybe_migrate_email_template_to_theme_mods();
	},
	11
);

/* ── 8. REST API ────────────────────────────────────────────────────── */
new AuthRestController();
$global_throttle = new GlobalThrottle();
$global_throttle->register();

add_action(
	'rest_api_init',
	function () {
		$translation_endpoint = new ResolveTranslation();
		$translation_endpoint->register();

		$translations_dict = new GetTranslations();
		$translations_dict->register();

		$font_download = new FontDownload();
		$font_download->register();

		$blog_query = new BlogQuery();
		$blog_query->register();

		$search_query = new SearchQuery();
		$search_query->register();
	}
);

/* ── 9. Search auto-indexing: BlazingSun\Search\SearchSubscriber (hooks.php). ── */
