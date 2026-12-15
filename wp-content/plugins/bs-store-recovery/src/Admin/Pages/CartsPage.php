<?php
/**
 * Abandoned carts → the list (filters: status, kind, contact, dates) and one cart's detail with its timeline,
 * messages, "Send next reminder now" and "Mark as lost".
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Admin\Pages\CustomerViewPage;
use BlazingSun\Store\Admin\Pages\NotifyAdmin;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Model\Customer;
use BlazingSun\Store\Notify\LogRepository;
use BlazingSun\Store\Notify\NotificationFactory;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\StoreRecovery\Controller\ExtensionController;
use BlazingSun\StoreRecovery\Service\Abandonment;
use BlazingSun\StoreRecovery\Service\RecoveryLink;
use BlazingSun\StoreRecovery\Service\Repository;

/**
 * List or detail (?id=<followed cart>).
 */
final class CartsPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-recovery-carts';

	private const PER_PAGE = 30;

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file BS Store's main file.
	 */
	public function __construct( private readonly Configuration $config, string $plugin_file ) {
		unset( $plugin_file );
	}

	/**
	 * The shared Notifications style (cards, timeline) of BS Store.
	 */
	public static function styles(): void {
		$file = WP_PLUGIN_DIR . '/bs-store/assets/css/notify-admin.css';
		wp_enqueue_style( 'bs-store-notify-admin', plugins_url( 'assets/css/notify-admin.css', WP_PLUGIN_DIR . '/bs-store/bs-store.php' ), array(), is_readable( $file ) ? (string) filemtime( $file ) : '1' );
	}

	/**
	 * Status names.
	 *
	 * @return array<string,array{0:string,1:string}> Status => label, colour.
	 */
	public static function statuses(): array {
		return array(
			Abandonment::ACTIVE    => array( __( 'In progress', 'bs-store-recovery' ), '#dbeafe' ),
			Abandonment::ABANDONED => array( __( 'Abandoned', 'bs-store-recovery' ), '#f59e0b' ),
			Abandonment::RECOVERED => array( __( 'Recovered', 'bs-store-recovery' ), '#15803d' ),
			Abandonment::CONVERTED => array( __( 'Ordered', 'bs-store-recovery' ), '#a7f3d0' ),
			Abandonment::LOST      => array( __( 'Lost', 'bs-store-recovery' ), '#d1d5db' ),
		);
	}

	/**
	 * Checkout step names.
	 *
	 * @return array<string,string>
	 */
	public static function steps(): array {
		return array(
			''                => __( 'Cart only', 'bs-store-recovery' ),
			'summary'         => __( 'Checkout: summary', 'bs-store-recovery' ),
			'login'           => __( 'Checkout: sign in or guest', 'bs-store-recovery' ),
			'address'         => __( 'Checkout: address', 'bs-store-recovery' ),
			'shipping'        => __( 'Checkout: shipping', 'bs-store-recovery' ),
			'payment'         => __( 'Checkout: payment', 'bs-store-recovery' ),
			'payment_started' => __( 'Payment started, not finished', 'bs-store-recovery' ),
		);
	}

	/**
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_recovery_send', array( $this, 'handle_send' ) );
		add_action( 'admin_post_bs_store_recovery_lost', array( $this, 'handle_lost' ) );
	}

	/**
	 * "Send next reminder now".
	 */
	public function handle_send(): void {
		NotifyAdmin::guard( 'bs_store_recovery_cart' );
		$row = $this->posted_row();
		if ( null === $row || Abandonment::ABANDONED !== $row['status'] ) {
			NotifyAdmin::back( self::SLUG, 'failed', array( 'id' => null === $row ? 0 : (int) $row['id_recovery_cart'] ) );
		}
		$result = ( new ExtensionController( $GLOBALS['wpdb'], $this->config ) )->sender()->send_now( $row );
		/* translators: 1: channel, 2: reason. */
		NotifyAdmin::remember( $result->ok() ? '' : sprintf( __( 'Not sent (%1$s): %2$s', 'bs-store-recovery' ), '' === $result->channel ? '—' : $result->channel, $result->error ) );
		NotifyAdmin::back( self::SLUG, $result->ok() ? 'sent' : 'failed', array( 'id' => (int) $row['id_recovery_cart'] ) );
	}

	/**
	 * "Mark as lost".
	 */
	public function handle_lost(): void {
		NotifyAdmin::guard( 'bs_store_recovery_cart' );
		$row  = $this->posted_row();
		$repo = new Repository( $GLOBALS['wpdb'] );
		$done = null !== $row && ! in_array( (string) $row['status'], Abandonment::CLOSED, true ) && $repo->update(
			(int) $row['id_recovery_cart'],
			array(
				'status'      => Abandonment::LOST,
				'date_closed' => Repository::dt( time() ),
			)
		);
		if ( $done ) {
			$repo->event( (int) $row['id_recovery_cart'], 'lost', array( 'detail' => 'admin' ) );
		}
		NotifyAdmin::back( self::SLUG, $done ? 'saved' : 'failed', array( 'id' => null === $row ? 0 : (int) $row['id_recovery_cart'] ) );
	}

	/**
	 * Prints the list or the detail.
	 */
	public function render(): void {
		self::styles();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- chooses what is shown.
		$id   = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$repo = new Repository( $GLOBALS['wpdb'] );
		$row  = $id > 0 ? $repo->find( $id ) : null;
		if ( null !== $row ) {
			$this->detail( $repo, $row );
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters and paging only choose what is shown.
		$filters = array(
			'status'  => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'kind'    => isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '',
			'contact' => isset( $_GET['contact'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET['contact'] ) ), 0, 100 ) : '',
			'from'    => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'      => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
		);
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$filters['status'] = isset( self::statuses()[ $filters['status'] ] ) ? $filters['status'] : '';
		$filters['kind']   = in_array( $filters['kind'], array( 'cart', 'checkout' ), true ) ? $filters['kind'] : '';
		$page              = $repo->page( $filters, $paged, self::PER_PAGE );

		$bs_store_recovery = array(
			'rows'     => $page['rows'],
			'total'    => $page['total'],
			'pages'    => (int) ceil( $page['total'] / self::PER_PAGE ),
			'paged'    => $paged,
			'filters'  => $filters,
			'statuses' => self::statuses(),
			'steps'    => self::steps(),
			'view'     => static fn( int $row_id ): string => admin_url( 'admin.php?page=' . self::SLUG . '&id=' . $row_id ),
			'notice'   => NotifyAdmin::notice(),
		);
		require dirname( BS_STORE_RECOVERY_FILE ) . '/templates/admin/carts.php';
	}

	/**
	 * One cart.
	 *
	 * @param Repository          $repo Rows.
	 * @param array<string,mixed> $row  Row.
	 */
	private function detail( Repository $repo, array $row ): void {
		$customer = (int) $row['id_customer'] > 0 ? Customer::find( (int) $row['id_customer'] ) : null;
		$days     = max( 1, (int) $this->config->get( 'BS_RECOVERY_LINK_DAYS', '14' ) );
		$messages = ( new LogRepository( $GLOBALS['wpdb'] ) )->page(
			array(
				'object_type' => 'recovery_cart',
				'object_id'   => (int) $row['id_recovery_cart'],
			),
			1,
			50
		);

		$bs_store_recovery = array(
			'row'      => $row,
			'items'    => (array) json_decode( (string) $row['items'], true ),
			'events'   => $repo->events( (int) $row['id_recovery_cart'] ),
			'messages' => $messages['rows'],
			'customer' => null === $customer ? null : array(
				'name' => trim( $customer->get( 'firstname' ) . ' ' . $customer->get( 'lastname' ) ),
				'url'  => CustomerViewPage::url( $customer->id() ),
				'type' => 1 === (int) $customer->get( 'is_guest' ) ? __( 'Guest', 'bs-store-recovery' ) : __( 'Customer', 'bs-store-recovery' ),
			),
			'order'    => (int) $row['id_order'] > 0 ? OrderAdmin::order_url( (int) $row['id_order'] ) : '',
			'link'     => add_query_arg( RecoveryLink::ARG, RecoveryLink::token( (int) $row['id_recovery_cart'], 0, time() + $days * DAY_IN_SECONDS, NotificationFactory::secret() ), home_url( '/' ) ),
			'statuses' => self::statuses(),
			'steps'    => self::steps(),
			'back'     => admin_url( 'admin.php?page=' . self::SLUG ),
			'notice'   => NotifyAdmin::notice( NotifyAdmin::recall() ),
			'money'    => fn( float $amount ): string => ( new ExtensionController( $GLOBALS['wpdb'], $this->config ) )->format_price( $amount, (int) $row['id_currency'] ),
		);
		require dirname( BS_STORE_RECOVERY_FILE ) . '/templates/admin/cart.php';
	}

	/**
	 * Row named in the posted form.
	 *
	 * @return array<string,mixed>|null
	 */
	private function posted_row(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller checked the nonce first.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;

		return $id > 0 ? ( new Repository( $GLOBALS['wpdb'] ) )->find( $id ) : null;
	}
}
