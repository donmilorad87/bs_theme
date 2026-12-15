<?php
/**
 * AssetEnqueueSubscriber — loads the frontend CSS/JS bundles (main app,
 * auth page, profile page), dequeues WordPress core bloat we don't
 * need, strips emoji/RSD/WLW/oEmbed head tags, and ensures the
 * `bs_theme` cookie is set before output starts.
 *
 * @package BlazingSun\Theme\Asset
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Asset;

use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Hooks\HookSubscriberInterface;

final class AssetEnqueueSubscriber implements HookSubscriberInterface {

	private const MAX_LANGUAGES = 50;

	public function get_subscribed_hooks(): array {
		return array(
			'wp_enqueue_scripts' => array(
				array( 'enqueue_frontend_scripts' ),
				array( 'dequeue_bloat', 200 ),
			),
			'init'               => array(
				array( 'set_default_theme_cookie', 1 ),
				array( 'remove_head_bloat' ),
				array( 'keep_php_template_block_styles_in_head' ),
			),
			'wp_head'            => array( 'print_theme_boot_script', 0 ),
			'wp_footer'          => array( 'print_php_template_import_map', 9 ),
		);
	}

	public function enqueue_frontend_scripts(): void {
		$css_path = get_template_directory() . '/assets/frontend/css/app.css';
		wp_enqueue_style(
			'blazing-sun-app-css',
			get_template_directory_uri() . '/assets/frontend/css/app.css',
			array(),
			bs_get_asset_version( $css_path ),
		);

		$js_path = get_template_directory() . '/assets/frontend/js/app.js';
		wp_enqueue_script(
			'blazing-sun-app-js',
			get_template_directory_uri() . '/assets/frontend/js/app.js',
			array(),
			bs_get_asset_version( $js_path ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			),
		);

		if ( get_theme_mod( 'bs_social_share_enabled', true ) ) {
			$share_js_path = get_template_directory() . '/assets/frontend/js/share.js';
			wp_register_script(
				'blazing-sun-share-js',
				get_template_directory_uri() . '/assets/frontend/js/share.js',
				array(),
				bs_get_asset_version( $share_js_path ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				),
			);
		}

		if ( function_exists( 'bs_languages_enabled' ) && bs_languages_enabled() ) {
			$this->inject_language_cookie_js();
		}
		$this->inject_translation_data();

		$user_management_enabled = function_exists( 'bs_user_management_enabled' ) ? bs_user_management_enabled() : true;
		if ( $user_management_enabled && is_page_template( array( 'login.php', 'register.php', 'forgot-password.php' ) ) ) {
			$this->enqueue_bundle( 'auth', 'frontend-auth', 'auth-app' );
		}
		if ( $user_management_enabled && is_page_template( 'profile.php' ) ) {
			$this->enqueue_bundle( 'profile', 'frontend-profile', 'profile-app' );
		}
	}

	public function dequeue_bloat(): void {
		if ( is_admin() ) {
			return;
		}
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'classic-theme-styles' );
		// 'global-styles' stays: it carries the core layout classes (is-layout-flex, …) that page content relies on.
	}

	/*
	 * The theme ships block templates (templates/*.html) next to its PHP templates, so
	 * WordPress treats it as a block theme and assumes every block is rendered before
	 * wp_head. On a PHP template the blocks render after it. The two methods below give
	 * those pages what core gives a classic theme.
	 */

	/**
	 * Move block styles that are printed after wp_head back into the <head>.
	 */
	public function keep_php_template_block_styles_in_head(): void {
		add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', 0 );
		add_action( 'wp_template_enhancement_output_buffer_started', 'wp_hoist_late_printed_styles' );
	}

	/**
	 * Print the script-module import map once the PHP template has rendered its blocks.
	 */
	public function print_php_template_import_map(): void {
		if ( ! did_action( 'get_header' ) ) {
			return;
		}
		wp_script_modules()->print_import_map();
		wp_script_modules()->print_script_module_preloads();
	}

	public function set_default_theme_cookie(): void {
		if ( headers_sent() ) {
			return;
		}
		if ( isset( $_COOKIE['bs_theme'] ) ) {
			$value = sanitize_text_field( wp_unslash( $_COOKIE['bs_theme'] ) );
			if ( 'dark' === $value || 'light' === $value ) {
				return;
			}
		}
		// In GDPR mode the default is stored only with consent; a theme the visitor picks is stored by theme-switcher.ts.
		if ( GdprSettings::allows( 'bs_theme' ) ) {
			setcookie( 'bs_theme', 'light', time() + 31536000, '/', '', is_ssl(), false );
		}
		$_COOKIE['bs_theme'] = 'light';
	}

	/**
	 * Set <html data-theme> before the first paint. Printed from wp_head so the
	 * PHP templates (header.php) and the block templates both get it.
	 */
	public function print_theme_boot_script(): void {
		?>
		<script>
		(function(){
			var c = document.cookie.match(/(?:^|;\s*)bs_theme=(light|dark)/);
			var t = c ? c[1] : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
			document.documentElement.setAttribute('data-theme', t);
			if (!c && (<?php echo GdprSettings::js_consent_test( 'bs_theme' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed JavaScript expression built by the theme. ?>)) {
				document.cookie = 'bs_theme=' + t + ';path=/;max-age=31536000;SameSite=Lax';
			}
		})();
		</script>
		<?php
	}

	public function remove_head_bloat(): void {
		/* Emoji detection script + inline CSS (~20 KB). */
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_head', 'wp_emoji_loader_script', 7 );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		add_filter( 'emoji_svg_url', '__return_false' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

		/* Discovery + generator tags nobody needs. */
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	}

	private function enqueue_bundle( string $handle_suffix, string $dir, string $filename ): void {
		$css_path = get_template_directory() . '/assets/' . $dir . '/css/' . $filename . '.css';
		wp_enqueue_style(
			'blazing-sun-' . $handle_suffix . '-css',
			get_template_directory_uri() . '/assets/' . $dir . '/css/' . $filename . '.css',
			array( 'blazing-sun-app-css' ),
			bs_get_asset_version( $css_path ),
		);

		$js_path = get_template_directory() . '/assets/' . $dir . '/js/' . $filename . '.js';
		wp_enqueue_script(
			'blazing-sun-' . $handle_suffix . '-js',
			get_template_directory_uri() . '/assets/' . $dir . '/js/' . $filename . '.js',
			array( 'blazing-sun-app-js' ),
			bs_get_asset_version( $js_path ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			),
		);
	}

	private function inject_language_cookie_js(): void {
		$enabled_langs = wp_json_encode( $this->enabled_language_iso2_list() );
		// A language the visitor clicks is always remembered; the automatic one only with consent in GDPR mode.
		$has_consent    = GdprSettings::js_consent_test( 'bs_lang' );
		$lang_cookie_js = '(function(){var langs=' . $enabled_langs . "||[];function setLang(iso){if(!iso){return;}if(langs.length&&langs.indexOf(iso)===-1){return;}var secure=location.protocol==='https:'?';secure':'';document.cookie='bs_lang='+encodeURIComponent(iso)+';path=/;max-age=31536000;SameSite=Lax'+secure;}document.addEventListener('click',function(e){var link=e.target.closest('.bs-ls-lk');if(!link){return;}var iso=(link.getAttribute('data-iso2')||'').toLowerCase();setLang(iso);});document.addEventListener('DOMContentLoaded',function(){if(!" . $has_consent . "){return;}var iso=(window.bsTranslationData&&window.bsTranslationData.iso2)||document.documentElement.lang||'';iso=(iso||'').toLowerCase();if(iso.indexOf('-')!==-1){iso=iso.split('-')[0];}if(iso.length!==2){return;}var path=location.pathname||'/';var prefix='/' + iso + '/';if(path===('/'+iso) || path.indexOf(prefix)===0){setLang(iso);}});})();";
		wp_add_inline_script( 'blazing-sun-app-js', $lang_cookie_js );
	}

	private function inject_translation_data(): void {
		if ( ! function_exists( 'bs_get_translator' ) ) {
			return;
		}
		$translations = bs_get_translator()->get_all_translations();
		$payload      = array(
			'iso2'         => function_exists( 'bs_get_current_language' ) ? bs_get_current_language() : 'en',
			'translations' => is_array( $translations ) ? $translations : array(),
		);
		wp_add_inline_script(
			'blazing-sun-app-js',
			'window.bsTranslationData = ' . wp_json_encode( $payload ) . ';',
			'before',
		);
	}

	/**
	 * @return array<int, string>
	 */
	private function enabled_language_iso2_list(): array {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return array( 'en' );
		}
		$list  = array();
		$count = 0;
		foreach ( bs_get_language_manager()->get_enabled() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			if ( ! empty( $lang['iso2'] ) ) {
				$list[] = sanitize_key( (string) $lang['iso2'] );
			}
		}
		$list = array_values( array_unique( array_filter( $list ) ) );
		return empty( $list ) ? array( 'en' ) : $list;
	}
}
