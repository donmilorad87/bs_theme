<?php
/**
 * Clears the theme's static HTML cache when the catalogue changes, so visitors never get stale store pages.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Controller;

use BlazingSun\Optimization\StaticCacheGenerator;

/**
 * The theme keeps whole pages as files (Optimization → Page Cache) and clears them itself when posts, menus or bs_*
 * options change; store data lives in its own tables, so the store tells it:
 *
 * - every back-office request of the store that can change something (admin-post.php actions bs_store_*, where every
 *   store screen saves, and writes through the store webservice) clears the cache when it finishes;
 * - any other code that changes what a catalogue page shows (an order lowering stock, a price-rule import, …) calls
 *   do_action( 'bs_store_catalog_changed' ).
 *
 * The theme clears the whole cache (it has no finer step); pages refill on their next visit.
 */
final class StorefrontCacheController {

	/** Whether this request already asked for a clear. */
	private bool $pending = false;

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'bs_store_catalog_changed', array( $this, 'clear_later' ) );
		add_action( 'admin_init', array( $this, 'watch_admin_request' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'watch_rest_request' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'clear' ) );
	}

	/**
	 * Asks for a clear at the end of the request (once, however many changes were made).
	 */
	public function clear_later(): void {
		$this->pending = true;
	}

	/**
	 * A store action in wp-admin (save, delete, toggle, import, …) may change a catalogue page.
	 */
	public function watch_admin_request(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the action name; the handler checks its own nonce.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( str_starts_with( $action, 'bs_store_' ) && 'admin-post.php' === basename( $this->script_name() ) ) {
			$this->pending = true;
		}
	}

	/**
	 * A write through the store webservice may change a catalogue page.
	 *
	 * @param mixed            $result  Response so far (passed through untouched).
	 * @param \WP_REST_Server  $server  Server.
	 * @param \WP_REST_Request $request Request.
	 * @return mixed
	 */
	public function watch_rest_request( $result, $server, $request ) {
		unset( $server );
		if ( $request instanceof \WP_REST_Request && 'GET' !== $request->get_method() && str_starts_with( ltrim( $request->get_route(), '/' ), WebserviceController::API_NAMESPACE . '/' ) ) {
			$this->pending = true;
		}

		return $result;
	}

	/**
	 * Clears the static HTML cache when something asked for it and the theme's cache is on.
	 */
	public function clear(): void {
		if ( ! $this->pending ) {
			return;
		}
		$this->pending = false;
		if ( class_exists( StaticCacheGenerator::class ) && StaticCacheGenerator::is_enabled() ) {
			StaticCacheGenerator::purge();
		}
	}

	/**
	 * Path of the PHP script that answers this request.
	 */
	private function script_name(): string {
		return isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
	}
}
