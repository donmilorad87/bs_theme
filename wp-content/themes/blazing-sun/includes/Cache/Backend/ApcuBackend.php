<?php
/**
 * APCu-backed cache backend.
 *
 * Fast, in-process, shared across all PHP requests on the same SAPI worker.
 * Not shared across multiple FPM workers — for cross-worker sharing use
 * RedisBackend or HybridBackend.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Backend;

final class ApcuBackend implements BackendInterface {

	private readonly bool $available;

	public function __construct() {
		$this->available = $this->detect();
	}

	public function is_available(): bool {
		return $this->available;
	}

	public function get( string $key ): mixed {
		if ( ! $this->available ) {
			return null;
		}
		$success = false;
		$value   = apcu_fetch( $key, $success );
		return $success ? $value : null;
	}

	public function set( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->available ) {
			return false;
		}
		return (bool) apcu_store( $key, $value, max( 0, $ttl ) );
	}

	public function add( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->available ) {
			return false;
		}
		return (bool) apcu_add( $key, $value, max( 0, $ttl ) );
	}

	public function replace( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->available ) {
			return false;
		}
		if ( ! apcu_exists( $key ) ) {
			return false;
		}
		return (bool) apcu_store( $key, $value, max( 0, $ttl ) );
	}

	public function delete( string $key ): bool {
		if ( ! $this->available ) {
			return false;
		}
		return (bool) apcu_delete( $key );
	}

	public function increment( string $key, int $offset = 1 ): int|false {
		if ( ! $this->available ) {
			return false;
		}
		$success = false;
		$result  = apcu_inc( $key, $offset, $success );
		return $success && is_int( $result ) ? $result : false;
	}

	public function decrement( string $key, int $offset = 1 ): int|false {
		if ( ! $this->available ) {
			return false;
		}
		$success = false;
		$result  = apcu_dec( $key, $offset, $success );
		if ( ! $success || ! is_int( $result ) ) {
			return false;
		}
		if ( $result < 0 ) {
			apcu_store( $key, 0 );
			return 0;
		}
		return $result;
	}

	public function flush(): bool {
		if ( ! $this->available ) {
			return false;
		}
		return (bool) apcu_clear_cache();
	}

	public function name(): string {
		return 'apcu';
	}

	public function stats(): array {
		if ( ! $this->available ) {
			return array( 'available' => false );
		}
		$info = function_exists( 'apcu_cache_info' ) ? apcu_cache_info( true ) : array();
		$sma  = function_exists( 'apcu_sma_info' ) ? apcu_sma_info( true ) : array();
		return array(
			'available'  => true,
			'hits'       => (int) ( $info['num_hits'] ?? 0 ),
			'misses'     => (int) ( $info['num_misses'] ?? 0 ),
			'entries'    => (int) ( $info['num_entries'] ?? 0 ),
			'memory'     => (int) ( $sma['seg_size'] ?? 0 ) - (int) ( $sma['avail_mem'] ?? 0 ),
			'memory_max' => (int) ( $sma['seg_size'] ?? 0 ),
		);
	}

	private function detect(): bool {
		if ( ! extension_loaded( 'apcu' ) ) {
			return false;
		}
		if ( ! function_exists( 'apcu_enabled' ) || ! apcu_enabled() ) {
			return false;
		}
		/* Project-wide kill-switch: a marker file disables APCu without removing the extension. */
		$marker = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/.apcu-disabled' : '';
		if ( '' !== $marker && file_exists( $marker ) ) {
			return false;
		}
		return true;
	}
}
