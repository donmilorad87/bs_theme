<?php
/**
 * BlockSubscriber — registers the theme's custom post types, block
 * types, block pattern category + patterns, the block-editor
 * translation picker and sidebar-panel assets, plus the `blazing-sun`
 * block-editor category itself.
 *
 * @package BlazingSun\Theme\Block
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Block;

use BlazingSun\Cpt\ContactFormCpt;
use BlazingSun\Cpt\ContactMessageCpt;
use BlazingSun\Hooks\HookSubscriberInterface;
use BlazingSun\Multilang\TranslationService;
use WP_Admin_Bar;
use WP_Block_Patterns_Registry;

final class BlockSubscriber implements HookSubscriberInterface {

	private const BLOCK_TYPES = array(
		'team-members',
		'blog-filter',
		'blog-category',
		'sidebar-content',
		'sidebar',
		'unprotected-page',
		'protected-page',
		'admin-page',
		'site-element',
		'popup',
	);

	private const MAX_PATTERN_FILES = 50;

	public function get_subscribed_hooks(): array {
		return array(
			'init'                        => array(
				array( 'register_cpts' ),
				array( 'register_blocks' ),
				array( 'register_pattern_categories' ),
				array( 'register_patterns' ),
			),
			'enqueue_block_editor_assets' => array(
				array( 'enqueue_translation_picker' ),
				array( 'enqueue_library_editor' ),
			),
			'block_categories_all'        => array( 'register_block_categories', 10, 2 ),
			'render_block_core/shortcode' => array( 'render_shortcode_block' ),
			'admin_bar_menu'              => array( 'fix_edit_site_link', 41, 1 ),
		);
	}

	/**
	 * On a page rendered by a PHP template there is no block template to edit, and core's
	 * "Edit Site" link then opens the Site Editor on a blank screen. Send it to the
	 * editor's start page instead.
	 */
	public function fix_edit_site_link( mixed $wp_admin_bar ): void {
		global $_wp_current_template_id;
		if ( ! ( $wp_admin_bar instanceof WP_Admin_Bar ) || ! empty( $_wp_current_template_id ) ) {
			return;
		}
		if ( null === $wp_admin_bar->get_node( 'site-editor' ) ) {
			return;
		}
		$wp_admin_bar->add_node(
			array(
				'id'   => 'site-editor',
				'href' => admin_url( 'site-editor.php' ),
			)
		);
	}

	/**
	 * Run the shortcode inside a Shortcode block. In a block template WordPress runs
	 * shortcodes before it expands patterns, so one that sits in a pattern is otherwise
	 * printed as raw text.
	 */
	public function render_shortcode_block( mixed $content ): string {
		return do_shortcode( (string) $content );
	}

	public function register_cpts(): void {
		( new ContactMessageCpt() )->register();
		( new ContactFormCpt() )->register();
	}

	public function register_blocks(): void {
		$dir = get_template_directory() . '/includes/Blocks/';
		/* One frontend module for both blog blocks (block.json: viewScriptModule). */
		wp_register_script_module(
			'blazing-sun/blog-view',
			get_template_directory_uri() . '/includes/Blocks/shared/blog-view.js',
			array( '@wordpress/interactivity' ),
			(string) filemtime( $dir . 'shared/blog-view.js' )
		);
		foreach ( self::BLOCK_TYPES as $slug ) {
			register_block_type( $dir . $slug );
		}

		/* The block library: every folder in library/ is a block, rendered by PHP. */
		require_once $dir . 'shared/render-helpers.php';
		wp_register_script_module(
			'blazing-sun/library-view',
			get_template_directory_uri() . '/includes/Blocks/shared/library-view.js',
			array( '@wordpress/interactivity' ),
			(string) filemtime( $dir . 'shared/library-view.js' )
		);
		foreach ( ( new BlockLibrary( $dir . 'library' ) )->folders() as $folder ) {
			register_block_type( $folder );
		}
	}

	/**
	 * Load the one editor script that serves every library block, with their field lists.
	 */
	public function enqueue_library_editor(): void {
		$dir = get_template_directory() . '/includes/Blocks/';
		wp_enqueue_script(
			'bs-library-editor',
			get_template_directory_uri() . '/includes/Blocks/shared/library-editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			(string) filemtime( $dir . 'shared/library-editor.js' ),
			true
		);
		wp_add_inline_script(
			'bs-library-editor',
			'window.bsLibraryBlocks = ' . wp_json_encode( ( new BlockLibrary( $dir . 'library' ) )->fields() ) . ';',
			'before'
		);
	}

	public function register_pattern_categories(): void {
		register_block_pattern_category(
			'blazing-sun',
			array( 'label' => __( 'Blazing Sun', 'blazing-sun' ) ),
		);
	}

	public function register_patterns(): void {
		$dir = get_template_directory() . '/includes/Patterns';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$files = glob( $dir . '/*.php' );
		if ( ! is_array( $files ) ) {
			return;
		}

		$headers = array(
			'title'         => 'Title',
			'slug'          => 'Slug',
			'categories'    => 'Categories',
			'keywords'      => 'Keywords',
			'description'   => 'Description',
			'viewportWidth' => 'Viewport Width',
			'blockTypes'    => 'Block Types',
			'inserter'      => 'Inserter',
		);

		$count = 0;
		foreach ( $files as $file ) {
			if ( $count >= self::MAX_PATTERN_FILES ) {
				break;
			}
			++$count;
			$this->register_pattern_file( (string) $file, $headers );
		}
	}

	public function register_block_categories( mixed $categories, mixed $context ): mixed {
		if ( ! is_array( $categories ) ) {
			return $categories;
		}
		array_unshift(
			$categories,
			array(
				'slug'  => 'blazing-sun',
				'title' => __( 'Blazing Sun', 'blazing-sun' ),
			),
		);
		return $categories;
	}

	public function enqueue_translation_picker(): void {
		$this->enqueue_js_with_style( 'bs-translation-picker', '/includes/Blocks/shared/translation-picker.js', '/includes/Blocks/shared/translation-picker.css', array( 'wp-element', 'wp-components', 'wp-i18n' ), array( 'wp-components' ) );

		/* Shared chip styles used by the inline preview. */
		$this->enqueue_style_if_exists( 'bs-inline-translation-preview', '/includes/Blocks/shared/inline-translation-preview.css' );

		wp_localize_script(
			'bs-translation-picker',
			'bsTranslationPickerData',
			array(
				'keys' => class_exists( TranslationService::class ) ? TranslationService::get_all_keys() : array(),
			),
		);

		$this->enqueue_editor_translator();
		$this->enqueue_post_editor_panels();
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function register_pattern_file( string $file, array $headers ): void {
		$data = get_file_data( $file, $headers );
		if ( empty( $data['title'] ) || empty( $data['slug'] ) ) {
			return;
		}
		if ( WP_Block_Patterns_Registry::get_instance()->is_registered( $data['slug'] ) ) {
			return;
		}

		ob_start();
		include $file;
		$content = ob_get_clean();
		if ( empty( $content ) ) {
			return;
		}

		$pattern = array(
			'title'   => $data['title'],
			'content' => $content,
		);
		if ( ! empty( $data['categories'] ) ) {
			$pattern['categories'] = array_map( 'trim', explode( ',', (string) $data['categories'] ) );
		}
		if ( ! empty( $data['keywords'] ) ) {
			$pattern['keywords'] = array_map( 'trim', explode( ',', (string) $data['keywords'] ) );
		}
		if ( ! empty( $data['description'] ) ) {
			$pattern['description'] = $data['description'];
		}
		if ( ! empty( $data['viewportWidth'] ) ) {
			$pattern['viewportWidth'] = (int) $data['viewportWidth'];
		}
		if ( ! empty( $data['blockTypes'] ) ) {
			$pattern['blockTypes'] = array_map( 'trim', explode( ',', (string) $data['blockTypes'] ) );
		}
		if ( isset( $data['inserter'] ) && '' !== $data['inserter'] ) {
			$pattern['inserter'] = ! in_array( strtolower( (string) $data['inserter'] ), array( 'no', 'false' ), true );
		}

		register_block_pattern( (string) $data['slug'], $pattern );
	}

	private function enqueue_editor_translator(): void {
		$path = get_template_directory() . '/includes/Blocks/shared/editor-translator.js';
		wp_enqueue_script(
			'bs-editor-translator',
			get_template_directory_uri() . '/includes/Blocks/shared/editor-translator.js',
			array(),
			(string) filemtime( $path ),
			true,
		);

		$translations = function_exists( 'bs_get_translator' ) ? bs_get_translator()->get_all_translations() : array();
		wp_localize_script(
			'bs-editor-translator',
			'bsTranslationPreviewData',
			array(
				'iso2'         => function_exists( 'bs_get_current_language' ) ? bs_get_current_language() : 'en',
				'translations' => is_array( $translations ) ? $translations : array(),
			),
		);
	}

	private function enqueue_post_editor_panels(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		/* SEO analysis engine must load before the SEO sidebar panel. */
		$this->enqueue_script_if_exists( 'bs-seo-analysis-engine', '/includes/Blocks/shared/seo-analysis-engine.js', array() );
		$this->enqueue_seo_sidebar_panel();
		$this->enqueue_style_if_exists( 'bs-seo-sidebar-panel', '/includes/Blocks/shared/seo-sidebar-panel.css', array( 'wp-components' ) );

		$this->enqueue_script_if_exists(
			'bs-translation-preview',
			'/includes/Blocks/shared/translation-preview.js',
			array( 'bs-editor-translator', 'wp-element', 'wp-data', 'wp-plugins', 'wp-edit-post', 'wp-i18n' ),
		);
		$this->enqueue_style_if_exists( 'bs-translation-preview', '/includes/Blocks/shared/translation-preview.css' );

		$this->enqueue_script_if_exists(
			'bs-inline-translation-preview',
			'/includes/Blocks/shared/inline-translation-preview.js',
			array( 'bs-editor-translator', 'wp-data', 'wp-block-editor' ),
		);
		$this->enqueue_style_if_exists( 'bs-inline-translation-preview', '/includes/Blocks/shared/inline-translation-preview.css' );

		$this->enqueue_custom_assets_sidebar_panel();
		$this->enqueue_style_if_exists( 'bs-custom-assets-sidebar-panel', '/includes/Blocks/shared/custom-assets-sidebar-panel.css', array( 'wp-components' ) );
	}

	private function enqueue_custom_assets_sidebar_panel(): void {
		$path  = get_template_directory() . '/includes/Blocks/shared/custom-assets-sidebar-panel.js';
		$asset = get_template_directory() . '/includes/Blocks/shared/custom-assets-sidebar-panel.asset.php';
		if ( ! file_exists( $path ) || ! file_exists( $asset ) ) {
			return;
		}
		/** @var array{dependencies: array<int, string>, version?: string} $deps */
		$deps = include $asset;

		/* Enqueue WP's bundled CodeMirror + CSSLint/JSHint so CSS and JS
			get syntax highlighting + error squiggles in the sidebar. */
		$css_editor_settings = wp_enqueue_code_editor( array( 'type' => 'text/css' ) );
		$js_editor_settings  = wp_enqueue_code_editor( array( 'type' => 'text/javascript' ) );

		wp_enqueue_script(
			'bs-custom-assets-sidebar-panel',
			get_template_directory_uri() . '/includes/Blocks/shared/custom-assets-sidebar-panel.js',
			$deps['dependencies'],
			(string) filemtime( $path ),
			true,
		);

		wp_set_script_translations(
			'bs-custom-assets-sidebar-panel',
			'blazing-sun',
			get_template_directory() . '/languages',
		);

		wp_localize_script(
			'bs-custom-assets-sidebar-panel',
			'bsCustomAssetsEditor',
			array(
				'css' => is_array( $css_editor_settings ) ? $css_editor_settings : false,
				'js'  => is_array( $js_editor_settings ) ? $js_editor_settings : false,
			),
		);
	}

	private function enqueue_seo_sidebar_panel(): void {
		$path  = get_template_directory() . '/includes/Blocks/shared/seo-sidebar-panel.js';
		$asset = get_template_directory() . '/includes/Blocks/shared/seo-sidebar-panel.asset.php';
		if ( ! file_exists( $path ) || ! file_exists( $asset ) ) {
			return;
		}
		/** @var array{dependencies: array<int, string>, version?: string} $deps */
		$deps = include $asset;
		wp_enqueue_script(
			'bs-seo-sidebar-panel',
			get_template_directory_uri() . '/includes/Blocks/shared/seo-sidebar-panel.js',
			array_merge( $deps['dependencies'], array( 'bs-seo-analysis-engine' ) ),
			(string) filemtime( $path ),
			true,
		);

		wp_set_script_translations(
			'bs-seo-sidebar-panel',
			'blazing-sun',
			get_template_directory() . '/languages',
		);

		$logo_id  = (int) get_theme_mod( 'custom_logo', 0 );
		$logo_url = $logo_id > 0 ? (string) wp_get_attachment_image_url( $logo_id, 'full' ) : '';

		wp_localize_script(
			'bs-seo-sidebar-panel',
			'bsSeoSidebarData',
			array(
				'defaultOgImage' => esc_url( (string) get_option( 'bs_seo_global_default_og_image', '' ) ),
				'siteLogo'       => esc_url( $logo_url ),
			),
		);
	}

	/**
	 * @param array<int, string> $script_deps
	 * @param array<int, string> $style_deps
	 */
	private function enqueue_js_with_style( string $handle, string $js_rel, string $css_rel, array $script_deps, array $style_deps ): void {
		$js_path  = get_template_directory() . $js_rel;
		$css_path = get_template_directory() . $css_rel;
		wp_enqueue_script( $handle, get_template_directory_uri() . $js_rel, $script_deps, (string) filemtime( $js_path ), true );
		wp_enqueue_style( $handle, get_template_directory_uri() . $css_rel, $style_deps, (string) filemtime( $css_path ) );
	}

	/**
	 * @param array<int, string> $deps
	 */
	private function enqueue_script_if_exists( string $handle, string $rel, array $deps ): void {
		$path = get_template_directory() . $rel;
		if ( ! file_exists( $path ) ) {
			return;
		}
		wp_enqueue_script( $handle, get_template_directory_uri() . $rel, $deps, (string) filemtime( $path ), true );
	}

	/**
	 * @param array<int, string> $deps
	 */
	private function enqueue_style_if_exists( string $handle, string $rel, array $deps = array() ): void {
		$path = get_template_directory() . $rel;
		if ( ! file_exists( $path ) ) {
			return;
		}
		wp_enqueue_style( $handle, get_template_directory_uri() . $rel, $deps, (string) filemtime( $path ) );
	}
}
