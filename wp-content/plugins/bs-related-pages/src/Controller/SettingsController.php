<?php
/**
 * Blazing Sun Theme → Add-ons → BS Related Pages: where related pages apply, and the heading.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

namespace BlazingSun\RelatedPages\Controller;

use BlazingSun\RelatedPages\Service\Settings;

/**
 * Connects Settings to templates/admin/settings.php through the WordPress
 * Settings API (options.php checks the nonce and the capability).
 */
final class SettingsController {

	public const PAGE  = 'bs-related-pages';
	public const GROUP = 'bs_related_pages';

	/**
	 * Hook suffix of the page, set when the menu is built.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct( private readonly string $plugin_file ) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registers the option with its sanitiser.
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
			)
		);
	}

	/**
	 * Adds the page to the Blazing Sun Theme menu (listed under its Add-ons); under Tools when the Blazing Sun theme is not active.
	 */
	public function add_page(): void {
		$parent     = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hook = (string) add_submenu_page( $parent, __( 'BS Related Pages', 'bs-related-pages' ), __( 'BS Related Pages', 'bs-related-pages' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $post_types['attachment'] );

		$bs_related_pages = array(
			'settings'   => Settings::get(),
			'post_types' => $post_types,
		);

		require dirname( $this->plugin_file ) . '/templates/admin/settings.php';
	}

	/**
	 * Loads the Blazing Sun admin look on the settings page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}
		$shared = dirname( $this->plugin_file ) . '/assets/css/bs-admin.css';
		// Every bs-* plugin ships the same file under this handle; WordPress keeps the first one registered.
		wp_register_style( 'bs-plugin-admin', plugins_url( 'assets/css/bs-admin.css', $this->plugin_file ), array(), is_readable( $shared ) ? (string) filemtime( $shared ) : '1.0.0' );
		wp_enqueue_style( 'bs-plugin-admin' );
	}
}
