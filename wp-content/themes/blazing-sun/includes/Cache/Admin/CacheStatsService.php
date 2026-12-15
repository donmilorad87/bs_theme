<?php
/**
 * Admin-side cache stats provider.
 *
 * Surfaces APCu and Redis status / counters to the Optimization admin
 * tab. Called by the admin partial directly (server-side render) and by
 * an AJAX endpoint that polls the stats panel.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Admin;

use BlazingSun\Cache\Backend\ApcuBackend;
use BlazingSun\Cache\Backend\HybridBackend;
use BlazingSun\Cache\Backend\RedisBackend;
use BlazingSun\Cache\BackendMode;
use BlazingSun\Cache\CacheConfig;

final class CacheStatsService {

	/**
	 * Snapshot suitable for JSON serialization in the admin UI.
	 *
	 * @return array{
	 *     mode: string,
	 *     active_backend: string,
	 *     apcu: array<string, mixed>,
	 *     redis: array<string, mixed>,
	 *     memcached: array<string, mixed>,
	 *     hits: int,
	 *     misses: int
	 * }
	 */
	public function snapshot(): array {
		global $wp_object_cache;

		$config = CacheConfig::from_option( CacheConfig::from_env() );
		$apcu   = ( new ApcuBackend() )->stats();
		$redis  = ( new RedisBackend(
			host: $config->redis_host(),
			port: $config->redis_port(),
			password: $config->redis_password(),
			database: $config->redis_db(),
		) )->stats();

		$active = 'unknown';
		$hits   = 0;
		$misses = 0;
		if ( is_object( $wp_object_cache ) && method_exists( $wp_object_cache, 'backend' ) ) {
			$backend = $wp_object_cache->backend();
			$active  = $backend->name();
			$stats   = $backend->stats();
			if ( isset( $stats['l1']['hits'], $stats['l1']['misses'] ) ) {
				$hits   = (int) $stats['l1']['hits'];
				$misses = (int) $stats['l1']['misses'];
			}
			if ( isset( $stats['l2']['hits'] ) ) {
				$hits += (int) $stats['l2']['hits'];
			}
			if ( isset( $stats['l2']['misses'] ) ) {
				$misses += (int) $stats['l2']['misses'];
			}
		}

		return array(
			'mode'           => $config->mode()->value,
			'active_backend' => $active,
			'apcu'           => $apcu,
			'redis'          => $redis,
			'memcached'      => $config->make_memcached()->stats(),
			'hits'           => $hits,
			'misses'         => $misses,
		);
	}

	/**
	 * @return array<string, string>
	 */
	public function backend_choices(): array {
		return array(
			BackendMode::Hybrid->value    => __( 'Hybrid (APCu + Redis) — recommended', 'blazing-sun' ),
			BackendMode::Apcu->value      => __( 'APCu only (fastest, one server)', 'blazing-sun' ),
			BackendMode::Redis->value     => __( 'Redis only (shared between servers)', 'blazing-sun' ),
			BackendMode::Memcached->value => __( 'Memcached only (shared between servers)', 'blazing-sun' ),
			BackendMode::Runtime->value   => __( 'None (no persistent cache)', 'blazing-sun' ),
		);
	}

	/**
	 * Which backend choices can really work on this server right now.
	 *
	 * @param array<string, mixed> $snapshot Result of snapshot().
	 * @return array<string, bool>
	 */
	public function usable_choices( array $snapshot ): array {
		$apcu  = ! empty( $snapshot['apcu']['available'] );
		$redis = ! empty( $snapshot['redis']['available'] );
		return array(
			BackendMode::Hybrid->value    => $apcu || $redis,
			BackendMode::Apcu->value      => $apcu,
			BackendMode::Redis->value     => $redis,
			BackendMode::Memcached->value => ! empty( $snapshot['memcached']['available'] ),
			BackendMode::Runtime->value   => true,
		);
	}
}
