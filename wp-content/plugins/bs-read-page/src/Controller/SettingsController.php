<?php
/**
 * Blazing Sun Theme → Add-ons → BS Read Page: engine, OpenAI key, voices, reading instructions.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Controller;

use BlazingSun\ReadPage\Service\Settings;

/**
 * Connects Settings to templates/admin/settings.php through the WordPress
 * Settings API (options.php checks the nonce and the capability).
 */
final class SettingsController {

	public const PAGE  = 'bs-read-page';
	public const GROUP = 'bs_read_page';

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
				// Holds the API key: never load it on every request.
				'autoload'          => false,
			)
		);
	}

	/**
	 * Adds the page to the Blazing Sun Theme menu (listed on its Add-ons page); under Tools when the Blazing Sun theme is not active.
	 */
	public function add_page(): void {
		$parent     = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hook = (string) add_submenu_page( $parent, __( 'BS Read Page', 'bs-read-page' ), __( 'BS Read Page', 'bs-read-page' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$bs_read_page = array(
			'settings'     => Settings::get(),
			'key_external' => Settings::api_key_is_external(),
		);

		require dirname( $this->plugin_file ) . '/templates/admin/settings.php';
	}

	/**
	 * Loads the Blazing Sun admin look and the browser-voice picker on the settings page only.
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
		// Only the settings of the chosen engine are shown. Pure CSS, so it follows the radio buttons without a script;
		// the hidden fields are still submitted and keep their values.
		wp_add_inline_style(
			'bs-plugin-admin',
			'form:has(input[value="' . Settings::ENGINE_BROWSER . '"]:checked) [data-bs-read-page-engine="' . Settings::ENGINE_OPENAI . '"],'
			. 'form:has(input[value="' . Settings::ENGINE_OPENAI . '"]:checked) [data-bs-read-page-engine="' . Settings::ENGINE_BROWSER . '"]{display:none}',
		);
		$path = 'assets/js/admin/classes/VoicePicker.js';
		$file = dirname( $this->plugin_file ) . '/' . $path;

		wp_register_script_module( 'bs-read-page/admin-voice-picker', plugins_url( $path, $this->plugin_file ), array(), is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0' );
		wp_enqueue_script_module( 'bs-read-page/admin-voice-picker' );
	}
}
