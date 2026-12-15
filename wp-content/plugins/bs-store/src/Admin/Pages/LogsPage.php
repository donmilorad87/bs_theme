<?php
/**
 * Logs: the store log, newest first, with a button that empties it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Log;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\Logger;

/**
 * Logs page.
 */
final class LogsPage implements CustomScreenInterface {

	private const SLUG     = 'bs-store-logs';
	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Adds the "delete all" handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_logs_clear', array( $this, 'handle_clear' ) );
	}

	/**
	 * Deletes every log entry.
	 */
	public function handle_clear(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'bs_store_logs_clear' );
		global $wpdb;
		$done = ( new Logger( $wpdb, $this->config ) )->clear();
		wp_safe_redirect( add_query_arg( 'bs_store_notice', $done ? 'deleted' : 'failed', add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ) );
		exit;
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- paging and a fixed notice; nothing is changed.
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$code  = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		// phpcs:enable
		$page = Log::paginate(
			array(
				'orderby'  => 'id_log',
				'order'    => 'DESC',
				'per_page' => self::PER_PAGE,
				'paged'    => $paged,
			)
		);

		$bs_store = array(
			'rows'       => $page['rows'],
			'total'      => $page['total'],
			'pages'      => (int) ceil( $page['total'] / self::PER_PAGE ),
			'paged'      => $paged,
			'severities' => Log::severities(),
			'notice'     => match ( $code ) {
				'deleted' => array(
					'type' => 'success',
					'text' => __( 'The log is empty now.', 'bs-store' ),
				),
				'failed'  => array(
					'type' => 'error',
					'text' => __( 'The log could not be emptied. Try again.', 'bs-store' ),
				),
				default   => null,
			},
		);
		require dirname( $this->plugin_file ) . '/templates/admin/logs.php';
	}
}
