<?php
/**
 * Customer Service: the list of conversations and the page of one conversation (messages, reply, status, contact).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Model\Contact;
use BlazingSun\Store\Model\CustomerMessage;
use BlazingSun\Store\Model\CustomerThread;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\CustomerThreadService;

/**
 * Customer Service page.
 */
final class CustomerThreadsPage implements CustomScreenInterface {

	public const SLUG      = 'bs-store-customer-threads';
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
	 * Form handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_thread_update', array( $this, 'handle_update' ) );
		add_action( 'admin_post_bs_store_thread_reply', array( $this, 'handle_reply' ) );
	}

	/**
	 * Prints the list, or one conversation when the address names one.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		// phpcs:enable
		$thread   = $id > 0 ? CustomerThread::find( $id ) : null;
		$bs_store = array(
			'notice'   => $this->notice(),
			'contacts' => Contact::options(),
			'statuses' => self::statuses(),
			'thread'   => $thread,
			// BS_CUSTOMER_SERVICE_SIGNATURE: pre-filled in the reply box.
			'reply'    => (string) $this->config->get( 'BS_CUSTOMER_SERVICE_SIGNATURE', '' ),
		);
		if ( null !== $thread ) {
			$bs_store['messages'] = CustomerMessage::paginate(
				array(
					'where'    => array( 'id_customer_thread' => $thread->id() ),
					'orderby'  => 'date_add',
					// shortcut: shows the first 500 messages of a conversation; page it if a conversation ever gets longer.
					'per_page' => 500,
				)
			)['rows'];
		} else {
			$bs_store         += array(
				'status' => in_array( $status, CustomerThread::STATUSES, true ) ? $status : '',
				'paged'  => $paged,
			);
			$bs_store         += CustomerThread::paginate(
				array(
					'where'    => '' !== $bs_store['status'] ? array( 'status' => $bs_store['status'] ) : array(),
					'orderby'  => 'date_upd',
					'order'    => 'DESC',
					'per_page' => self::PER_PAGE,
					'paged'    => $paged,
				)
			);
			$bs_store['pages'] = (int) ceil( $bs_store['total'] / self::PER_PAGE );
		}
		require dirname( $this->plugin_file ) . '/templates/admin/customer-threads.php';
	}

	/**
	 * Saves the status and contact of a conversation.
	 */
	public function handle_update(): void {
		$thread = $this->posted_thread();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in posted_thread().
		$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$contact = isset( $_POST['id_contact'] ) ? absint( wp_unslash( $_POST['id_contact'] ) ) : 0;
		// phpcs:enable
		$done = in_array( $status, CustomerThread::STATUSES, true ) && ( 0 === $contact || null !== Contact::find( $contact ) );
		if ( $done ) {
			$thread->set( 'status', $status );
			$thread->set( 'id_contact', $contact );
			$done = $thread->save();
		}
		$this->redirect( $thread, $done ? 'saved' : 'failed' );
	}

	/**
	 * Stores and emails a reply.
	 */
	public function handle_reply(): void {
		$thread = $this->posted_thread();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in posted_thread().
		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$this->redirect( $thread, CustomerThreadService::reply( $thread, $message, get_current_user_id() ) ? 'sent' : 'failed' );
	}

	/**
	 * Status names.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		return array(
			'open'     => __( 'Open', 'bs-store' ),
			'closed'   => __( 'Closed', 'bs-store' ),
			'pending1' => __( 'Pending 1', 'bs-store' ),
			'pending2' => __( 'Pending 2', 'bs-store' ),
		);
	}

	/**
	 * Checks permission and nonce of a posted form and loads its conversation.
	 */
	private function posted_thread(): CustomerThread {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line, with the thread id in the nonce action.
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		check_admin_referer( self::SLUG . '-' . $id );
		$thread = CustomerThread::find( $id );
		if ( null === $thread ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}

		return $thread;
	}

	/**
	 * Back to the conversation with a notice code, and ends the request.
	 *
	 * @param CustomerThread $thread Conversation.
	 * @param string         $notice saved | sent | failed.
	 */
	private function redirect( CustomerThread $thread, string $notice ): never {
		$url = add_query_arg(
			array(
				'page'            => self::SLUG,
				'id'              => $thread->id(),
				'bs_store_notice' => $notice,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Notice for the code a redirect left in the address.
	 *
	 * @return array{type:string,text:string}|null
	 */
	private function notice(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks one of three fixed messages.
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';

		return match ( $code ) {
			'saved'  => array(
				'type' => 'success',
				'text' => __( 'Saved.', 'bs-store' ),
			),
			'sent'   => array(
				'type' => 'success',
				'text' => __( 'Your reply was sent and the conversation is now closed.', 'bs-store' ),
			),
			'failed' => array(
				'type' => 'error',
				'text' => __( 'That did not work. Write a reply before sending it; if the email could not be sent, check the site\'s email settings.', 'bs-store' ),
			),
			default  => null,
		};
	}
}
