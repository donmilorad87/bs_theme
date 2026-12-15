<?php
/**
 * Preferences → Store Pages: which WordPress page (built from BS Store blocks) shows the store, cart, checkout,
 * account, category and product pages, and making the missing ones.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Admin\CustomScreenInterface;
use BlazingSun\Store\Controller\AdminController;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\StorePages;

/**
 * The pages are made once on the first wp-admin request after the store is switched on; deleted ones come back only
 * with "Create missing pages" (a deleted page means the store page uses its built-in layout).
 */
final class StorePagesPage implements CustomScreenInterface {

	public const SLUG = 'bs-store-pages';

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
	 * Form handlers, and the first creation of the pages.
	 */
	public function register(): void {
		add_action( 'admin_post_bs_store_pages_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bs_store_pages_create', array( $this, 'handle_create' ) );
		$pages = StorePages::wordpress( $this->config );
		if ( $pages->never_created() && current_user_can( AdminController::CAPABILITY ) ) {
			$pages->create_missing( StorePages::pattern( ... ) );
		}
	}

	/**
	 * Saves the chosen pages.
	 */
	public function handle_save(): void {
		$this->guard();
		$done = true;
		foreach ( StorePages::SETTINGS as $key => $setting ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
			$id = isset( $_POST['page'][ $key ] ) ? absint( wp_unslash( $_POST['page'][ $key ] ) ) : 0;
			if ( $id > 0 && 'page' !== get_post_type( $id ) ) {
				$done = false;
				continue;
			}
			$done = $this->config->set( $setting, (string) $id ) && $done;
		}
		$this->redirect( $done ? 'saved' : 'failed' );
	}

	/**
	 * Creates the pages that are not in use.
	 */
	public function handle_create(): void {
		$this->guard();
		StorePages::wordpress( $this->config )->create_missing( StorePages::pattern( ... ) );
		$this->redirect( 'saved' );
	}

	/**
	 * Prints the page.
	 */
	public function render(): void {
		$pages    = StorePages::wordpress( $this->config );
		$bs_store = array(
			'slug'        => self::SLUG,
			'definitions' => StorePages::definitions(),
			'chosen'      => array_map( fn( string $setting ): int => (int) $this->config->get( $setting, '0' ), StorePages::SETTINGS ),
			'live'        => $pages->ids(),
			'choices'     => get_pages(
				array(
					'post_status' => 'publish,private',
					'sort_column' => 'post_title',
				)
			),
			'notice'      => OrderAdmin::notice(),
		);
		require dirname( $this->plugin_file ) . '/templates/admin/store-pages.php';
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
	 * Back to this page with a notice code.
	 *
	 * @param string $notice saved | failed.
	 */
	private function redirect( string $notice ): never {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => self::SLUG,
					'bs_store_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
