<?php
/**
 * AdminMenuSubscriber — registers the "Blazing Sun Theme" admin menu
 * page, enqueues its backend bundle, and wires every `wp_ajax_*`
 * handler to the right controller instance.
 *
 * The AJAX wiring lives here (rather than inside each controller as a
 * subscriber) because the routes are data-driven: which actions get
 * registered depends on the user-management + languages toggles, and
 * the target methods live on ThemeSettings / SeoSettings /
 * SearchSettings facades (kept as WP-friendly callable targets).
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Gdpr\Admin\GdprAdminController;
use BlazingSun\Gdpr\Admin\GdprRecordsController;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Search\SearchSettings;
use BlazingSun\Security\Admin\SecurityAdminController;
use BlazingSun\Seo\SeoSettings;
use BlazingSun\Theme\ThemeSettings;

final class AdminMenuSubscriber implements HookSubscriberInterface {

	private const MENU_SLUG = 'blazing-sun-settings';

	/** The Add-ons page: bs-* plugins add their page to this menu (admin_menu priority 20) and are listed there. */
	private const ADDONS_SLUG = 'bs-addons';

	/** @var array<string,string> Add-on page slug → title, filled by collect_addons(). */
	private array $addons = array();

	private const THEME_ACTIONS = array(
		'bs_admin_save_general_settings',
		'bs_admin_save_blog_settings',
		'bs_admin_get_contact_messages_count',
		'bs_admin_get_contact_forms',
		'bs_admin_get_contact_form',
		'bs_admin_save_contact_form',
		'bs_admin_delete_contact_form',
		'bs_admin_export_settings',
		'bs_admin_import_settings',
		'bs_admin_save_email_config',
		'bs_admin_save_optimization_settings',
		'bs_admin_prewarm_cache',
		'bs_admin_generate_static_cache',
		'bs_admin_purge_static_cache',
	);

	private const LANGUAGE_ACTIONS = array(
		'bs_admin_save_languages',
		'bs_admin_add_language',
		'bs_admin_remove_language',
		'bs_admin_set_default_language',
		'bs_admin_update_language',
		'bs_admin_get_translation_keys',
		'bs_admin_save_translation',
		'bs_admin_add_translation_key',
		'bs_admin_delete_translation_key',
		'bs_admin_export_translations',
		'bs_admin_import_translations',
		'bs_admin_get_pages_by_language',
		'bs_admin_save_page_translation',
		'bs_admin_duplicate_page',
	);

	private const SEO_ACTIONS = array(
		'bs_admin_save_seo_global',
		'bs_admin_load_seo_global',
		'bs_admin_save_seo_social',
		'bs_admin_save_seo_social_icons',
		'bs_admin_save_seo_contact_point',
		'bs_admin_save_seo_sitemap',
		'bs_admin_save_seo_llms',
		'bs_admin_generate_llms_txt',
		'bs_admin_save_seo_robots_txt',
		'bs_admin_load_seo_robots_txt',
		'bs_admin_save_seo_redirect',
		'bs_admin_load_seo_redirects',
		'bs_admin_save_seo_breadcrumbs',
		'bs_admin_get_seo_dashboard',
		'bs_admin_bulk_analyze_seo',
		'bs_admin_ping_search_engines',
		'bs_admin_get_sitemap_priorities',
		'bs_admin_save_sitemap_priorities',
		'bs_admin_get_sitemap_tree_types',
		'bs_admin_get_sitemap_tree_items',
		'bs_admin_get_sitemap_lang_counts',
		'bs_admin_save_sitemap_item',
		'bs_admin_regenerate_sitemap',
		'bs_admin_save_sitemap_order',
		'bs_admin_get_seo_hreflang_table',
		'bs_admin_save_seo_hreflang_table',
		'bs_admin_get_seo_hreflang_candidates',
	);

	private const SEARCH_ACTIONS = array(
		'bs_admin_search_reindex',
		'bs_admin_search_get_pages',
		'bs_admin_search_toggle_exclusion',
		'bs_admin_search_save_engine',
		'bs_admin_search_test_engine',
	);

	/**
	 * Each submenu page: [ slug, label, asset-dir, partial-path ].
	 * Key is the page identifier. slug becomes `?page=bs-{key}`.
	 * asset-dir is the folder under assets/ that holds the per-page Vite bundle.
	 * partial is the PHP template file rendered inside the WP admin wrap.
	 */
	private const SUBMENUS = array(
		'general'       => array( 'General', 'admin-general', 'general-settings.php' ),
		'optimization'  => array( 'Optimization', 'admin-optimization', 'optimization-settings.php' ),
		'blog'          => array( 'Blog', 'admin-blog', 'blog-settings.php' ),
		'export-import' => array( 'Export / Import', 'admin-export-import', 'export-import.php' ),
		'contact'       => array( 'Contact', 'admin-contact', 'contact-messaging.php' ),
		'languages'     => array( 'Languages', 'admin-languages', 'languages.php' ),
		'email'         => array( 'Email', 'admin-email', 'email-settings.php' ),
		'jwt'           => array( 'JWT Auth', 'admin-jwt', 'jwt-auth-settings.php' ),
		'search'        => array( 'Search', 'admin-search', 'search-settings.php' ),
		'seo'           => array( 'SEO', 'admin-seo', 'seo-settings.php' ),
		// No bundle: these pages are plain forms posting to admin-post.php.
		'migrations'    => array( 'Migrations', 'admin-migrations', 'migrations.php' ),
		'gdpr'          => array( 'GDPR', 'admin-gdpr', 'gdpr-settings.php' ),
		'security'      => array( 'Security', 'admin-security', 'security-settings.php' ),
		'addons'        => array( 'Add-ons', 'admin-addons', 'addons.php' ),
	);

	/** hook_suffix → submenu key, so enqueue can dispatch to the right bundle. */
	private array $page_hooks = array();

	public function get_subscribed_hooks(): array {
		return array(
			'admin_menu'            => array( 'register_admin_menu' ),
			// After the access checks, before the menu is printed.
			'admin_head'            => array( 'collect_addons' ),
			'admin_enqueue_scripts' => array( 'enqueue_admin_scripts', 10, 1 ),
			'init'                  => array( 'register_ajax_handlers' ),
		);
	}

	public function register_admin_menu(): void {
		$root = self::MENU_SLUG;

		add_menu_page(
			__( 'Blazing Sun Theme', 'blazing-sun' ),
			__( 'Blazing Sun Theme', 'blazing-sun' ),
			'manage_options',
			$root,
			array( $this, 'render_general' ),
			'dashicons-admin-customizer',
			61,
		);

		foreach ( self::SUBMENUS as $key => $meta ) {
			if ( 'gdpr' === $key && ! GdprSettings::enabled() ) {
				continue;
			}
			list( $label ) = $meta;
			$slug          = 'general' === $key ? $root : 'bs-' . $key;
			$hook          = (string) add_submenu_page(
				$root,
				(string) $label,
				(string) $label,
				'manage_options',
				$slug,
				array( $this, 'render_' . str_replace( '-', '_', $key ) ),
			);
			if ( '' !== $hook ) {
				$this->page_hooks[ $hook ] = $key;
			}
		}
	}

	/** CSS class of an add-on's entry in the menu: shown indented, as a child of "Add-ons". */
	private const ADDON_ITEM_CLASS = 'bs-addon-item';

	/**
	 * Lists the plugins' pages right below "Add-ons" in the menu (WordPress has no third menu level,
	 * so they are indented entries) and remembers them for the Add-ons page; hides Add-ons when there are none.
	 */
	public function collect_addons(): void {
		$own = array( self::MENU_SLUG );
		foreach ( array_keys( self::SUBMENUS ) as $key ) {
			$own[] = 'bs-' . $key;
		}

		$theme_items = array();
		$addon_items = array();
		foreach ( (array) ( $GLOBALS['submenu'][ self::MENU_SLUG ] ?? array() ) as $item ) {
			$slug = (string) ( $item[2] ?? '' );
			// Post type screens (Email Templates) are the theme's own.
			if ( '' === $slug || in_array( $slug, $own, true ) || str_contains( $slug, '.php' ) ) {
				$theme_items[] = $item;
				continue;
			}
			$this->addons[ $slug ] = (string) ( $item[3] ?? $item[0] );
			$item[4]               = trim( ( $item[4] ?? '' ) . ' ' . self::ADDON_ITEM_CLASS );
			$addon_items[]         = $item;
		}

		if ( array() === $addon_items ) {
			remove_submenu_page( self::MENU_SLUG, self::ADDONS_SLUG );
			return;
		}

		$ordered = array();
		foreach ( $theme_items as $item ) {
			$ordered[] = $item;
			if ( self::ADDONS_SLUG === ( $item[2] ?? '' ) ) {
				array_push( $ordered, ...$addon_items );
			}
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reordering this menu's own entries is the purpose.
		$GLOBALS['submenu'][ self::MENU_SLUG ] = $ordered;
	}

	public function render_addons(): void {
		$this->render_page( 'addons' );
	}

	public function render_general(): void {
		$this->render_page( 'general' );
	}

	public function render_optimization(): void {
		$this->render_page( 'optimization' );
	}

	public function render_blog(): void {
		$this->render_page( 'blog' );
	}

	public function render_export_import(): void {
		$this->render_page( 'export-import' );
	}

	public function render_contact(): void {
		$this->render_page( 'contact' );
	}

	public function render_languages(): void {
		$this->render_page( 'languages' );
	}

	public function render_email(): void {
		$this->render_page( 'email' );
	}

	public function render_jwt(): void {
		$this->render_page( 'jwt' );
	}

	public function render_search(): void {
		$this->render_page( 'search' );
	}

	public function render_seo(): void {
		$this->render_page( 'seo' );
	}

	public function render_migrations(): void {
		$this->render_page( 'migrations' );
	}

	public function render_gdpr(): void {
		$this->render_page( 'gdpr' );
	}

	public function render_security(): void {
		$this->render_page( 'security' );
	}

	private function render_page( string $key ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$meta = self::SUBMENUS[ $key ] ?? null;
		if ( null === $meta ) {
			return;
		}
		list( $label, , $partial ) = $meta;

		echo '<div class="wrap bs-admin-page">';
		echo '<div class="bs-admin-header"><h1>' . esc_html( (string) $label ) . '</h1></div>';
		include_once get_template_directory() . '/template-admin/partials/' . $partial;
		echo '</div>';
	}

	public function enqueue_admin_scripts( mixed $hook ): void {
		if ( ! is_string( $hook ) ) {
			return;
		}

		// The menu is on every admin screen, so this one rule is too.
		wp_add_inline_style( 'common', '#adminmenu .wp-submenu li.' . self::ADDON_ITEM_CLASS . ' > a{padding-left:26px}' );

		/* Resolve $hook → page key. Covers: (1) exact match against hooks
		 * returned by add_submenu_page, (2) the root `toplevel_page_{slug}`
		 * hook for the default General page (same slug as parent menu). */
		$key = $this->page_hooks[ $hook ] ?? null;
		if ( null === $key && 'toplevel_page_' . self::MENU_SLUG === $hook ) {
			$key = 'general';
		}
		if ( null === $key ) {
			return;
		}

		$meta = self::SUBMENUS[ $key ] ?? null;
		if ( null === $meta ) {
			return;
		}
		$asset_dir = $meta[1];

		wp_enqueue_media();

		$js_file = get_template_directory() . '/assets/' . $asset_dir . '/js/admin-app.js';
		// Pages without their own bundle (plain forms) borrow the General page's CSS for the shared admin look.
		$css_dir  = file_exists( get_template_directory() . '/assets/' . $asset_dir . '/css/app.css' ) ? $asset_dir : 'admin-general';
		$css_file = get_template_directory() . '/assets/' . $css_dir . '/css/app.css';

		if ( file_exists( $css_file ) ) {
			wp_enqueue_style(
				'blazing-sun-admin-' . $key . '-css',
				get_template_directory_uri() . '/assets/' . $css_dir . '/css/app.css',
				array(),
				(string) filemtime( $css_file ),
			);
		}

		$page_js_handle = '';
		if ( file_exists( $js_file ) ) {
			$page_js_handle = 'blazing-sun-admin-' . $key . '-js';
			wp_enqueue_script(
				$page_js_handle,
				get_template_directory_uri() . '/assets/' . $asset_dir . '/js/admin-app.js',
				array(),
				(string) filemtime( $js_file ),
				true,
			);
			wp_localize_script(
				$page_js_handle,
				'wpApiSettings',
				array( 'nonce' => wp_create_nonce( 'wp_rest' ) ),
			);
		}

		/* Legacy behaviour shim: the old monolithic admin-extra.{js,css}
		 * still holds the debounced save logic for toggles (general, blog,
		 * optimization, etc.). Enqueue it on every admin page until each
		 * page's save logic is ported into its own per-page TypeScript. */
		$extra_js  = get_template_directory() . '/assets/backend/js/admin-extra.js';
		$extra_css = get_template_directory() . '/assets/backend/css/admin-extra.css';
		if ( file_exists( $extra_css ) ) {
			wp_enqueue_style(
				'blazing-sun-admin-extra-css',
				get_template_directory_uri() . '/assets/backend/css/admin-extra.css',
				array(),
				(string) filemtime( $extra_css ),
			);
		}
		if ( file_exists( $extra_js ) ) {
			$deps = '' !== $page_js_handle ? array( $page_js_handle ) : array();
			wp_enqueue_script(
				'blazing-sun-admin-extra-js',
				get_template_directory_uri() . '/assets/backend/js/admin-extra.js',
				$deps,
				(string) filemtime( $extra_js ),
				true,
			);
		}
	}

	public function register_ajax_handlers(): void {
		if ( ! wp_doing_ajax() && ! is_admin() ) {
			return;
		}

		$settings = new ThemeSettings();
		foreach ( self::THEME_ACTIONS as $action ) {
			add_action( 'wp_ajax_' . $action, array( $settings, $action ) );
		}

		if ( (bool) bs_normalize_boolean( get_theme_mod( 'bs_languages_enabled', true ) ) ) {
			foreach ( self::LANGUAGE_ACTIONS as $action ) {
				add_action( 'wp_ajax_' . $action, array( $settings, $action ) );
			}
		}

		if ( (bool) bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) ) ) {
			add_action( 'wp_ajax_bs_admin_save_jwt_auth', array( $settings, 'bs_admin_save_jwt_auth' ) );
		}

		$seo = new SeoSettings();
		foreach ( self::SEO_ACTIONS as $action ) {
			add_action( 'wp_ajax_' . $action, array( $seo, $action ) );
		}

		$search = new SearchSettings();
		foreach ( self::SEARCH_ACTIONS as $action ) {
			add_action( 'wp_ajax_' . $action, array( $search, $action ) );
		}

		add_action( 'admin_post_' . MigrationsAdminController::ACTION, array( new MigrationsAdminController(), 'handle' ) );
		add_action( 'admin_post_' . GdprAdminController::ACTION, array( new GdprAdminController(), 'handle' ) );
		add_action( 'admin_post_' . GdprAdminController::EXPORT_ACTION, array( new GdprAdminController(), 'export' ) );
		add_action( 'admin_post_' . GdprAdminController::RETENTION_ACTION, array( new GdprAdminController(), 'run_retention' ) );
		foreach ( GdprRecordsController::ACTIONS as $action => $method ) {
			// Built on demand: the controller resolves its services from the container.
			add_action(
				'admin_post_' . $action,
				static function () use ( $method ): void {
					call_user_func( array( new GdprRecordsController(), $method ) );
				}
			);
		}
		add_action( 'admin_post_' . SecurityAdminController::ACTION, array( new SecurityAdminController(), 'handle' ) );
	}
}
