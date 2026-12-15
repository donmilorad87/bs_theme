<?php
/**
 * Notifications → Message log: every message sent or tried, filtered by channel, status and date, with "Send again".
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Notify\ChannelRegistry;
use BlazingSun\Store\Notify\LogRepository;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Service\Configuration;

/**
 * Read-only list plus one handler.
 */
final class NotifyLogPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-notify-log';

	private const PER_PAGE = 50;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Main plugin file.
	 */
	public function __construct(
		private readonly Configuration $config,
		private readonly string $plugin_file
	) {}

	/**
	 * Form handler.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_notify_resend', array( $this, 'handle_resend' ) );
	}

	/**
	 * Sends a logged message again through its channel.
	 */
	public function handle_resend(): void {
		NotifyAdmin::guard( 'bs_store_notify_resend' );
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$id  = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$row = ( new LogRepository( $wpdb ) )->find( $id );
		$ok  = null !== $row && null !== $row['payload'] && NotificationFactory::service( $wpdb, $this->config )->retry( $row )->ok();
		NotifyAdmin::back( self::SLUG, $ok ? 'sent' : 'failed' );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and paging only choose what is shown.
		$filters = array(
			'channel' => isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '',
			'status'  => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'from'    => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'      => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
		);
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$filters['channel'] = isset( ChannelRegistry::IDS[ $filters['channel'] ] ) ? $filters['channel'] : '';
		$filters['status']  = in_array( $filters['status'], LogRepository::STATUSES, true ) ? $filters['status'] : '';
		$page               = ( new LogRepository( $wpdb ) )->page( $filters, $paged, self::PER_PAGE );
		wp_enqueue_style( 'bs-store-notify-admin', plugins_url( 'assets/css/notify-admin.css', $this->plugin_file ), array(), (string) filemtime( dirname( $this->plugin_file ) . '/assets/css/notify-admin.css' ) );

		$bs_store = array(
			'rows'     => $page['rows'],
			'total'    => $page['total'],
			'pages'    => (int) ceil( $page['total'] / self::PER_PAGE ),
			'paged'    => $paged,
			'filters'  => $filters,
			'channels' => array_map( static fn( $c ): string => $c->label(), NotificationFactory::registry( $this->config )->all() ),
			'statuses' => array(
				'sent'     => __( 'Sent', 'bs-store' ),
				'failed'   => __( 'Failed', 'bs-store' ),
				'skipped'  => __( 'Skipped', 'bs-store' ),
				'retrying' => __( 'Will be retried', 'bs-store' ),
			),
			'colors'   => array(
				'sent'     => '#15803d',
				'failed'   => '#b91c1c',
				'skipped'  => '#d1d5db',
				'retrying' => '#f59e0b',
			),
			'notice'   => NotifyAdmin::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/notify-log.php';
	}
}
