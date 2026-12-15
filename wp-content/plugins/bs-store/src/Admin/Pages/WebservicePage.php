<?php
/**
 * Webservice: the keys other programs (an ERP) use to reach the store API, and what each key may do.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Controller\WebserviceController;
use BlazingSun\Store\Model\WebserviceAccount;
use BlazingSun\Store\Model\WebservicePermission;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\WebserviceAuth;
use BlazingSun\Store\Service\WebserviceResources;

/**
 * Webservice page: list of keys, and a form with the permissions grid.
 */
final class WebservicePage implements CustomScreenInterface {

	private const SLUG = 'bs-store-webservice';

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
	 * Adds the save and delete handlers.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_webservice_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_webservice_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Creates or updates a key and its permissions. A new key is kept for one page view so it can be shown once.
	 */
	public function handle_save(): void {
		$this->guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$id          = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$description = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '';
		$posted      = isset( $_POST['permissions'] ) && is_array( $_POST['permissions'] ) ? map_deep( wp_unslash( $_POST['permissions'] ), 'sanitize_text_field' ) : array();
		$active      = isset( $_POST['active'] ) ? 1 : 0;
		// phpcs:enable
		$account = $id > 0 ? WebserviceAccount::find( $id ) : new WebserviceAccount();
		if ( null === $account ) {
			wp_die( esc_html__( 'This item no longer exists.', 'bs-store' ), '', array( 'response' => 404 ) );
		}
		$key = '';
		if ( 0 === $id ) {
			$key = WebserviceAuth::generate_key();
			$account->set( 'key_hash', WebserviceAuth::hash_key( $key ) );
		}
		$account->set( 'description', $description );
		$account->set( 'active', $active );

		$done = $account->save() && WebservicePermission::replace( $account->id(), $this->grid( $posted ) );
		if ( '' !== $key && $account->id() > 0 ) {
			// An option, not a transient: with an object cache that only lives for one request a transient is gone after the redirect.
			update_option( 'bs_store_ws_key_' . get_current_user_id(), $key, false );
		}
		$this->redirect(
			$account->id() > 0 ? array(
				'action' => 'edit',
				'id'     => $account->id(),
			) : array( 'action' => 'new' ),
			$done ? 'saved' : 'failed'
		);
	}

	/**
	 * Deletes a key and its permissions.
	 */
	public function handle_delete(): void {
		$this->guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in guard().
		$account = WebserviceAccount::find( isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0 );
		$done    = null !== $account && WebservicePermission::replace( $account->id(), array() ) && $account->delete();
		$this->redirect( array(), $done ? 'deleted' : 'failed' );
	}

	/**
	 * Prints the list or the form.
	 */
	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- choosing what to show; nothing is changed.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$id     = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$code   = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		// phpcs:enable
		$account = 'edit' === $action ? WebserviceAccount::find( $id ) : null;
		$form    = 'new' === $action || null !== $account;

		$bs_store = array(
			'enabled'   => '1' === $this->config->get( 'BS_WEBSERVICE', '0' ),
			'api_url'   => rest_url( WebserviceController::API_NAMESPACE . '/' ),
			'notice'    => $this->notice( $code ),
			'url'       => static fn( array $args = array() ): string => self::url( $args ),
			'form'      => $form,
			'account'   => $account ?? new WebserviceAccount(),
			'grid'      => null !== $account ? WebservicePermission::grid( $account->id() ) : array(),
			'resources' => WebserviceResources::names(),
			'methods'   => WebservicePermission::METHODS,
			'new_key'   => $form ? $this->take_new_key() : '',
			'accounts'  => $form ? array() : WebserviceAccount::paginate( array( 'per_page' => 500 ) )['rows'],
		);
		require dirname( $this->plugin_file ) . '/templates/admin/webservice.php';
	}

	/**
	 * Address that deletes a key.
	 *
	 * @param int $id Account id.
	 */
	public static function delete_url( int $id ): string {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'bs_store_webservice_delete',
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			self::SLUG
		);
	}

	/**
	 * Keeps only known resources and methods of a posted grid.
	 *
	 * @param array<mixed> $posted permissions[resource][] = method.
	 * @return array<string,string[]>
	 */
	private function grid( array $posted ): array {
		$grid = array();
		foreach ( WebserviceResources::names() as $resource ) {
			$methods = isset( $posted[ $resource ] ) && is_array( $posted[ $resource ] ) ? $posted[ $resource ] : array();
			$methods = array_values( array_intersect( WebservicePermission::METHODS, $methods ) );
			if ( array() !== $methods ) {
				$grid[ $resource ] = $methods;
			}
		}

		return $grid;
	}

	/**
	 * The key created just before this page view, removed as it is read so it is shown only once.
	 */
	private function take_new_key(): string {
		$option = 'bs_store_ws_key_' . get_current_user_id();
		$key    = (string) get_option( $option, '' );
		if ( '' !== $key ) {
			delete_option( $option );
		}

		return $key;
	}

	/**
	 * Address of this page.
	 *
	 * @param array<string,int|string> $args Extra query arguments.
	 */
	private static function url( array $args ): string {
		return add_query_arg( array( 'page' => self::SLUG ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Stops the request unless the user may manage the store and sent a valid nonce.
	 */
	private function guard(): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::SLUG );
	}

	/**
	 * Redirects back to this page with a notice code and ends the request.
	 *
	 * @param array<string,int|string> $args   Query arguments.
	 * @param string                   $notice saved | deleted | failed.
	 */
	private function redirect( array $args, string $notice ): never {
		wp_safe_redirect( self::url( $args + array( 'bs_store_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Notice for the code a redirect left in the address.
	 *
	 * @param string $code saved | deleted | failed.
	 * @return array{type:string,text:string}|null
	 */
	private function notice( string $code ): ?array {
		return match ( $code ) {
			'saved'   => array(
				'type' => 'success',
				'text' => __( 'Saved.', 'bs-store' ),
			),
			'deleted' => array(
				'type' => 'success',
				'text' => __( 'Deleted. Programs using this key can no longer connect.', 'bs-store' ),
			),
			'failed'  => array(
				'type' => 'error',
				'text' => __( 'Not saved. Try again.', 'bs-store' ),
			),
			default   => null,
		};
	}
}
