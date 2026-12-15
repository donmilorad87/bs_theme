<?php
/**
 * AJAX endpoints for the Optimization → Cache panel.
 *
 * Three actions:
 *  - bs_admin_cache_stats        Live JSON snapshot of APCu + Redis state.
 *  - bs_admin_cache_save_backend Switch the cache backend mode (apcu|redis|memcached|hybrid|runtime).
 *  - bs_admin_cache_flush        Flush all groups, a specific group, or just one tier.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Admin;

use BlazingSun\Cache\BackendMode;
use BlazingSun\Cache\CacheConfig;
use BlazingSun\Infrastructure\Filesystem\WordPressFilesystem;
use BlazingSun\Cache\InvalidationService;

final class CacheAjaxController {

	private const NONCE_ACTION = 'bs_cache_admin_nonce';

	private const CAPABILITY = 'manage_options';

	public static function register(): void {
		$controller = new self();
		add_action( 'wp_ajax_bs_admin_cache_stats', array( $controller, 'handle_stats' ) );
		add_action( 'wp_ajax_bs_admin_cache_save_backend', array( $controller, 'handle_save_backend' ) );
		add_action( 'wp_ajax_bs_admin_cache_flush', array( $controller, 'handle_flush' ) );
	}

	public function handle_stats(): void {
		$this->verify();
		wp_send_json_success( ( new CacheStatsService() )->snapshot() );
	}

	public function handle_save_backend(): void {
		$this->verify();
		$mode_raw = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['mode'] ) ) : '';
		$mode     = BackendMode::tryFrom( $mode_raw );
		if ( null === $mode ) {
			wp_send_json_error( array( 'message' => 'Invalid backend mode.' ), 400 );
		}
		/* Empty the old backend first, so a later switch back cannot serve stale values. */
		InvalidationService::instance()->flush_all();
		if ( ! ( new WordPressFilesystem() )->write( CacheConfig::mode_file(), $mode->value ) ) {
			wp_send_json_error( array( 'message' => 'Could not write wp-content/.bs-cache-backend. Make wp-content writable or set WORDPRESS_CACHE_BACKEND.' ), 500 );
		}

		/* Optional Redis connection overrides — only persist if provided. */
		foreach ( array( 'redis_host', 'redis_port', 'redis_password', 'redis_db' ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$value = sanitize_text_field( wp_unslash( (string) $_POST[ $field ] ) );
				update_option( 'bs_cache_' . $field, $value, false );
			}
		}
		// phpcs:enable

		wp_send_json_success(
			array(
				'message' => 'Cache backend updated. Reload to apply.',
				'mode'    => $mode->value,
			)
		);
	}

	public function handle_flush(): void {
		$this->verify();
		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( (string) $_POST['scope'] ) ) : 'all';
		$group = isset( $_POST['group'] ) ? sanitize_key( wp_unslash( (string) $_POST['group'] ) ) : '';
		// phpcs:enable

		$service = InvalidationService::instance();

		if ( 'group' === $scope && '' !== $group ) {
			$service->flush_groups( array( $group ) );
			wp_send_json_success( array( 'message' => 'Flushed group ' . $group ) );
		}

		$service->flush_all();
		wp_send_json_success( array( 'message' => 'Flushed all cache groups.' ) );
	}

	private function verify(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}
}
