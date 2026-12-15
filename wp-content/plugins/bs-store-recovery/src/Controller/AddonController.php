<?php
/**
 * Blazing Sun Theme → Add-ons → BS Abandoned Carts: the on/off switch. Everything else lives in the BS Store panel.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Controller;

use BlazingSun\Store\Controller\AdminController;

/**
 * The add-on page, added like BS Store's own (a submenu of the theme's menu that the theme moves to Add-ons).
 */
final class AddonController {

	public const PAGE           = 'bs-store-recovery';
	public const OPTION_ENABLED = 'bs_store_recovery_enabled';

	/**
	 * Hook suffix of the page.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Main plugin file.
	 */
	public function __construct( private readonly string $plugin_file ) {}

	/**
	 * Whether abandoned-cart reminders run: BS Store is on and so is this switch.
	 */
	public static function active(): bool {
		return AdminController::enabled() && '1' === get_option( self::OPTION_ENABLED, '0' );
	}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_bs_store_recovery_enable', array( $this, 'handle_enable' ) );
	}

	/**
	 * Adds the page (Blazing Sun Theme → Add-ons; Tools without the theme).
	 */
	public function add_page(): void {
		$parent     = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hook = (string) add_submenu_page( $parent, __( 'BS Abandoned Carts', 'bs-store-recovery' ), __( 'BS Abandoned Carts', 'bs-store-recovery' ), AdminController::CAPABILITY, self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * The shared add-on style on this page only.
	 *
	 * @param string $hook Hook suffix of the current page.
	 */
	public function enqueue( string $hook ): void {
		if ( '' !== $this->hook && $hook === $this->hook ) {
			$version = (string) get_file_data( $this->plugin_file, array( 'Version' => 'Version' ) )['Version'];
			wp_enqueue_style( 'bs-plugin-admin', plugins_url( 'assets/css/bs-admin.css', $this->plugin_file ), array(), $version );
			// The YES | NO switch of the store (BS Store is required, so its stylesheet is there).
			wp_enqueue_style( 'bs-store-admin', plugins_url( 'assets/css/store-admin.css', WP_PLUGIN_DIR . '/bs-store/bs-store.php' ), array(), $version );
			// The code block of the cron explanation (BS Store's Notifications style).
			wp_enqueue_style( 'bs-store-notify-admin', plugins_url( 'assets/css/notify-admin.css', WP_PLUGIN_DIR . '/bs-store/bs-store.php' ), array(), $version );
		}
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the saved notice.
		$saved             = isset( $_GET['bs_store_notice'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) );
		$bs_store_recovery = array(
			'enabled'       => '1' === get_option( self::OPTION_ENABLED, '0' ),
			'store_enabled' => AdminController::enabled(),
			'store_url'     => admin_url( 'admin.php?page=' . AdminController::ADDON_PAGE ),
			'dashboard_url' => admin_url( 'admin.php?page=bs-store-recovery-dashboard' ),
			'last_run'      => (int) get_option( ExtensionController::LAST_RUN, 0 ),
			'next_run'      => (int) wp_next_scheduled( ExtensionController::CRON ),
			'cron_off'      => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'saved'         => $saved,
		);
		require dirname( $this->plugin_file ) . '/templates/admin/addon.php';
	}

	/**
	 * Switches the reminders on or off.
	 */
	public function handle_enable(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store-recovery' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::PAGE );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked on the line above.
		update_option( self::OPTION_ENABLED, isset( $_POST['enabled'] ) ? '1' : '0' );
		wp_safe_redirect( add_query_arg( 'bs_store_notice', 'saved', admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}
}
