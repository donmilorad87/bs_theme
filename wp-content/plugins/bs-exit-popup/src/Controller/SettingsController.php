<?php
/**
 * Blazing Sun Theme → Add-ons → BS Exit Popup: the list of popups (first tab) and the settings (second tab).
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

namespace BlazingSun\ExitPopup\Controller;

use BlazingSun\ExitPopup\Service\PopupService;
use BlazingSun\ExitPopup\Service\Settings;
use WP_Post;

/**
 * Connects Settings to templates/admin/settings.php through the WordPress
 * Settings API (options.php checks the nonce and the capability), and keeps
 * the popup editor inside this page's menu entry.
 */
final class SettingsController {

	public const PAGE  = 'bs-exit-popup';
	public const GROUP = 'bs_exit_popup';

	/**
	 * Query argument that opens a popup at once, for whoever may edit it.
	 */
	public const PREVIEW_ARG = 'bs_exit_popup_preview';

	private const MAX_POPUPS = 200;

	/**
	 * Hook suffix of the page, set when the menu is built.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Menu the page sits in: the Blazing Sun Theme menu, or Tools without that theme.
	 *
	 * @var string
	 */
	private string $parent = 'tools.php';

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
		add_action( 'load-edit.php', array( $this, 'redirect_list_screen' ) );
		add_filter( 'parent_file', array( $this, 'highlight_parent_menu' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_page' ) );
	}

	/**
	 * Address of the page, on one of its tabs.
	 *
	 * @param string $tab '' for the popups, 'settings' for the settings.
	 */
	public static function url( string $tab = '' ): string {
		return admin_url( 'admin.php?page=' . self::PAGE . ( '' === $tab ? '' : '&tab=' . $tab ) );
	}

	/**
	 * Popups by title.
	 *
	 * @param list<string> $statuses Post statuses.
	 * @return list<WP_Post>
	 */
	public static function popups( array $statuses ): array {
		return array_values(
			get_posts(
				array(
					'post_type'        => PopupService::POST_TYPE,
					'post_status'      => $statuses,
					'posts_per_page'   => self::MAX_POPUPS,
					'orderby'          => 'title',
					'order'            => 'ASC',
					'suppress_filters' => false,
				)
			)
		);
	}

	/**
	 * WordPress' own list of popups is not used: its address opens the Popups tab.
	 */
	public function redirect_list_screen(): void {
		if ( PopupService::POST_TYPE !== ( $GLOBALS['typenow'] ?? '' ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * While a popup is edited, the menu the page sits in stays open…
	 *
	 * @param mixed $parent_file Menu WordPress would highlight.
	 * @return mixed
	 */
	public function highlight_parent_menu( $parent_file ) {
		return PopupService::POST_TYPE === ( $GLOBALS['typenow'] ?? '' ) ? $this->parent : $parent_file;
	}

	/**
	 * …with BS Exit Popup marked as the current page.
	 *
	 * @param mixed $submenu_file Entry WordPress would highlight.
	 * @return mixed
	 */
	public function highlight_page( $submenu_file ) {
		return PopupService::POST_TYPE === ( $GLOBALS['typenow'] ?? '' ) ? self::PAGE : $submenu_file;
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
		$this->parent = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hook   = (string) add_submenu_page( $this->parent, __( 'BS Exit Popup', 'bs-exit-popup' ), __( 'BS Exit Popup', 'bs-exit-popup' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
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
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only chooses which tab is shown.
		$tab = isset( $_GET['tab'] ) && 'settings' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'settings' : 'popups';

		$bs_exit_popup = array(
			'tab'        => $tab,
			'settings'   => Settings::get(),
			'post_types' => $post_types,
			'popups'     => self::popups( 'popups' === $tab ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : array( 'publish' ) ),
		);

		require dirname( $this->plugin_file ) . '/templates/admin/page.php';
	}

	/**
	 * Loads the Blazing Sun admin look on this page only.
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
