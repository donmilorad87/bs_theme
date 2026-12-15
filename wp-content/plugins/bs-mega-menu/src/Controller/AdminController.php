<?php
/**
 * The "Mega Menu" page in wp-admin and its AJAX endpoints.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Controller;

use BlazingSun\MegaMenu\Service\IconLibrary;
use BlazingSun\MegaMenu\Service\MenuService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Shows the builder and passes its requests to MenuService.
 */
final class AdminController {

	public const NONCE_ACTION = 'bs_mega_menu';

	private const PAGE_SLUG  = 'bs-mega-menu';
	private const CAPABILITY = 'manage_options';

	/**
	 * Script module name => array( file, modules it imports ).
	 */
	private const MODULES = array(
		'admin-tree-store'  => array( 'assets/js/admin/classes/TreeStore.js', array() ),
		'admin-ajax-client' => array( 'assets/js/admin/classes/AjaxClient.js', array() ),
		'admin-builder'     => array( 'assets/js/admin/classes/Builder.js', array() ),
		'admin'             => array( 'assets/js/admin/bootstrap.js', array( 'bs-mega-menu/admin-tree-store', 'bs-mega-menu/admin-ajax-client', 'bs-mega-menu/admin-builder' ) ),
	);

	/**
	 * Hook suffix of the page, set when the menu is built.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param MenuService $service     Menu logic.
	 * @param IconLibrary $icons       Icons a category may use.
	 * @param string      $plugin_file Absolute path of the plugin's main file.
	 */
	public function __construct(
		private readonly MenuService $service,
		private readonly IconLibrary $icons,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_bs_mega_menu_save', array( $this, 'handle_save' ) );
		add_action( 'wp_ajax_bs_mega_menu_search', array( $this, 'handle_search' ) );
	}

	/**
	 * Adds the page to the admin menu.
	 */
	public function add_page(): void {
		// In the Blazing Sun Theme menu (listed on its Add-ons page); under Tools when the Blazing Sun theme is not active.
		$parent     = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hook = (string) add_submenu_page( $parent, __( 'BS Mega Menu', 'bs-mega-menu' ), __( 'BS Mega Menu', 'bs-mega-menu' ), self::CAPABILITY, self::PAGE_SLUG, array( $this, 'render_page' ) );
	}

	/**
	 * Prints the builder page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$bs_mega_menu = array(
			'tree'      => $this->service->tree(),
			'icons'     => $this->icons->options(),
			'ajax_url'  => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( self::NONCE_ACTION ),
			'max_items' => MenuService::MAX_ITEMS,
			'strings'   => $this->script_strings(),
		);

		require dirname( $this->plugin_file ) . '/templates/admin/builder.php';
	}

	/**
	 * Loads the builder's style and scripts on its page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}

		$style  = dirname( $this->plugin_file ) . '/assets/css/admin.css';
		$shared = dirname( $this->plugin_file ) . '/assets/css/bs-admin.css';
		// Every bs-* plugin ships the same file under this handle; WordPress keeps the first one registered.
		wp_register_style( 'bs-plugin-admin', plugins_url( 'assets/css/bs-admin.css', $this->plugin_file ), array(), is_readable( $shared ) ? (string) filemtime( $shared ) : '1.0.0' );
		wp_enqueue_style(
			'bs-mega-menu-admin',
			plugins_url( 'assets/css/admin.css', $this->plugin_file ),
			array( 'bs-plugin-admin' ),
			is_readable( $style ) ? (string) filemtime( $style ) : '1.0.0'
		);

		foreach ( self::MODULES as $name => list( $path, $dependencies ) ) {
			$file = dirname( $this->plugin_file ) . '/' . $path;
			wp_register_script_module(
				'bs-mega-menu/' . $name,
				plugins_url( $path, $this->plugin_file ),
				$dependencies,
				is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0'
			);
		}
		wp_enqueue_script_module( 'bs-mega-menu/admin' );
	}

	/**
	 * AJAX: saves the whole menu.
	 */
	public function handle_save(): void {
		$this->authorize();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in authorize(); the JSON is decoded here and every field is validated in MenuService::normalize_tree().
		$tree = json_decode( isset( $_POST['tree'] ) ? (string) wp_unslash( $_POST['tree'] ) : '', true, 8 );
		if ( ! is_array( $tree ) ) {
			wp_send_json_error( array( 'message' => __( 'The menu could not be read. Reload the page and try again.', 'bs-mega-menu' ) ), 400 );
		}

		try {
			wp_send_json_success( array( 'tree' => $this->service->save_tree( $tree ) ) );
		} catch ( InvalidArgumentException $error ) {
			wp_send_json_error( array( 'message' => $error->getMessage() ), 400 );
		} catch ( RuntimeException $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed save must leave a trace.
			error_log( 'bs-mega-menu: ' . $error->getMessage() );
			wp_send_json_error( array( 'message' => __( 'The menu could not be saved. Nothing was changed.', 'bs-mega-menu' ) ), 500 );
		}
	}

	/**
	 * AJAX: pages, posts and terms matching what the editor typed in a URL field.
	 */
	public function handle_search(): void {
		$this->authorize();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorize().
		$query = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';

		wp_send_json_success( array( 'results' => $this->service->search_content( $query ) ) );
	}

	/**
	 * Stops the request unless it carries the page's nonce and comes from an administrator.
	 */
	private function authorize(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change the menu.', 'bs-mega-menu' ) ), 403 );
		}
	}

	/**
	 * Texts the builder script shows.
	 *
	 * @return array<string,string>
	 */
	private function script_strings(): array {
		return array(
			'category'    => __( 'Category', 'bs-mega-menu' ),
			'group'       => __( 'Group', 'bs-mega-menu' ),
			'link'        => __( 'Link', 'bs-mega-menu' ),
			'addGroup'    => __( 'Add group', 'bs-mega-menu' ),
			'addLink'     => __( 'Add link', 'bs-mega-menu' ),
			'label'       => __( 'Label', 'bs-mega-menu' ),
			'url'         => __( 'URL (/path/ or https://…) — type to search pages', 'bs-mega-menu' ),
			'badge'       => __( 'Badge', 'bs-mega-menu' ),
			'viewAll'     => __( '"View all" link text', 'bs-mega-menu' ),
			'icon'        => __( 'Icon', 'bs-mega-menu' ),
			'noIcon'      => __( 'No icon', 'bs-mega-menu' ),
			'drag'        => __( 'Drag to move', 'bs-mega-menu' ),
			'moveUp'      => __( 'Move up', 'bs-mega-menu' ),
			'moveDown'    => __( 'Move down', 'bs-mega-menu' ),
			'remove'      => __( 'Delete', 'bs-mega-menu' ),
			'confirmUndo' => __( 'Deleted. Save to make it permanent, or reload the page to bring it back.', 'bs-mega-menu' ),
			'unsaved'     => __( 'You have unsaved changes.', 'bs-mega-menu' ),
			'saving'      => __( 'Saving…', 'bs-mega-menu' ),
			'saved'       => __( 'Menu saved.', 'bs-mega-menu' ),
			'network'     => __( 'The server could not be reached. Your changes are still on this page; try saving again.', 'bs-mega-menu' ),
			'tooMany'     => __( 'The menu is full; delete an item before adding another.', 'bs-mega-menu' ),
		);
	}
}
