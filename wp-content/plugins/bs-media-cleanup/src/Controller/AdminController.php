<?php
/**
 * Blazing Sun Theme → Add-ons → BS Media Cleanup.
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

namespace BlazingSun\MediaCleanup\Controller;

use BlazingSun\MediaCleanup\Service\CleanupService;
use RuntimeException;

/**
 * The page and its three forms (scan, delete or keep, empty the keep list), each posting to admin-post.php.
 */
final class AdminController {

	public const PAGE = 'bs-media-cleanup';

	public const ACTION_SCAN  = 'bs_media_cleanup_scan';
	public const ACTION_APPLY = 'bs_media_cleanup_apply';
	public const ACTION_RESET = 'bs_media_cleanup_reset';

	/**
	 * Files shown per page view.
	 */
	private const PER_VIEW = 100;

	private const CAPABILITY = 'manage_options';

	/**
	 * Hook suffix of the page, set when the menu is built.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param CleanupService $service     Scans and deletes.
	 * @param string         $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly CleanupService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_' . self::ACTION_SCAN, array( $this, 'handle_scan' ) );
		add_action( 'admin_post_' . self::ACTION_APPLY, array( $this, 'handle_apply' ) );
		add_action( 'admin_post_' . self::ACTION_RESET, array( $this, 'handle_reset' ) );
	}

	/**
	 * Adds the page to the Blazing Sun Theme menu (listed under its Add-ons); under Tools when the Blazing Sun theme is not active.
	 */
	public function add_page(): void {
		$parent     = isset( $GLOBALS['admin_page_hooks']['blazing-sun-settings'] ) ? 'blazing-sun-settings' : 'tools.php';
		$this->hook = (string) add_submenu_page( $parent, __( 'BS Media Cleanup', 'bs-media-cleanup' ), __( 'BS Media Cleanup', 'bs-media-cleanup' ), self::CAPABILITY, self::PAGE, array( $this, 'render' ) );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}
		$scan = $this->service->last_scan();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- numbers and a flag set by the redirect after an action; only shown.
		$notice = array();
		foreach ( array( 'scanned', 'error', 'kept', 'reset', 'deleted', 'in_use', 'failed', 'cdn_failed', 'left' ) as $key ) {
			$notice[ $key ] = isset( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
		}
		$notice['done'] = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		// phpcs:enable

		$bs_media_cleanup = array(
			'scan'    => $scan,
			'shown'   => array_slice( $scan['unused'], 0, self::PER_VIEW, true ),
			'bytes'   => array_sum( $scan['unused'] ),
			'kept'    => count( $this->service->keep_list() ),
			'storage' => $this->service->storage(),
			'notice'  => $notice,
		);

		require dirname( $this->plugin_file ) . '/templates/admin/page.php';
	}

	/**
	 * Loads the Blazing Sun admin look and the "select all" box on this page only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook || $this->hook !== $hook ) {
			return;
		}
		$dir = dirname( $this->plugin_file );
		// Every bs-* plugin ships the same file under this handle; WordPress keeps the first one registered.
		wp_register_style( 'bs-plugin-admin', plugins_url( 'assets/css/bs-admin.css', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/css/bs-admin.css' ) );
		wp_enqueue_style( 'bs-plugin-admin' );
		wp_register_script_module( 'bs-media-cleanup/admin-select-all', plugins_url( 'assets/js/admin/classes/SelectAll.js', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/js/admin/classes/SelectAll.js' ) );
		wp_register_script_module( 'bs-media-cleanup/admin', plugins_url( 'assets/js/admin/bootstrap.js', $this->plugin_file ), array( 'bs-media-cleanup/admin-select-all' ), (string) filemtime( $dir . '/assets/js/admin/bootstrap.js' ) );
		wp_enqueue_script_module( 'bs-media-cleanup/admin' );
	}

	/**
	 * Form: scan the site.
	 */
	public function handle_scan(): void {
		$this->authorize();
		check_admin_referer( self::ACTION_SCAN );
		try {
			$this->service->scan();
		} catch ( RuntimeException $error ) {
			$this->fail( $error );
		}
		$this->back( array( 'done' => 'scan' ) );
	}

	/**
	 * Form: delete the ticked files, or keep them.
	 */
	public function handle_apply(): void {
		$this->authorize();
		check_admin_referer( self::ACTION_APPLY );
		$ids = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) ) : array();

		if ( isset( $_POST['keep'] ) ) {
			$this->back(
				array(
					'done' => 'keep',
					'kept' => $this->service->keep( $ids ),
				)
			);
		}
		// Deleting cannot be undone: the confirmation box must be ticked.
		if ( ! isset( $_POST['delete'] ) || empty( $_POST['confirm'] ) ) {
			$this->back( array( 'done' => 'unconfirmed' ) );
		}
		try {
			$result = $this->service->delete( $ids );
		} catch ( RuntimeException $error ) {
			$this->fail( $error );
		}
		$this->back( array( 'done' => 'delete' ) + $result );
	}

	/**
	 * Form: empty the keep list.
	 */
	public function handle_reset(): void {
		$this->authorize();
		check_admin_referer( self::ACTION_RESET );
		$this->service->reset_keep_list();
		$this->back( array( 'done' => 'reset' ) );
	}

	/**
	 * Stops anyone who may not manage the site. Each form handler checks its own nonce right after.
	 */
	private function authorize(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to clean up media.', 'bs-media-cleanup' ), 403 );
		}
	}

	/**
	 * Logs why a scan stopped and returns to the page with an error notice.
	 *
	 * @param RuntimeException $error What went wrong.
	 */
	private function fail( RuntimeException $error ): never {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the cause of a failed scan must leave a trace.
		error_log( 'BS Media Cleanup: ' . $error->getMessage() );
		$this->back( array( 'done' => 'error' ) );
	}

	/**
	 * Returns to the page.
	 *
	 * @param array<string,int|string> $result Shown as a notice.
	 */
	private function back( array $result ): never {
		wp_safe_redirect( add_query_arg( $result, admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}
}
