<?php
/**
 * Per-request in-memory cache backend.
 *
 * Used as the L0 layer inside TieredObjectCache (always-on, fastest, never
 * shared across requests) and as the safety net when both APCu and Redis
 * are unavailable.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Backend;

final class RuntimeBackend implements BackendInterface {

	/** @var array<string, mixed> */
	private array $store = array();

	/** @var array<string, int> Expiry timestamps (Unix seconds) keyed by cache key. 0 = no expiry. */
	private array $expires = array();

	private int $hits = 0;

	private int $misses = 0;

	public function is_available(): bool {
		return true;
	}

	public function get( string $key ): mixed {
		if ( ! $this->has_unexpired( $key ) ) {
			++$this->misses;
			return null;
		}
		++$this->hits;
		return $this->store[ $key ];
	}

	public function set( string $key, mixed $value, int $ttl = 0 ): bool {
		$this->store[ $key ]   = $value;
		$this->expires[ $key ] = $ttl > 0 ? time() + $ttl : 0;
		return true;
	}

	public function add( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( $this->has_unexpired( $key ) ) {
			return false;
		}
		return $this->set( $key, $value, $ttl );
	}

	public function replace( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->has_unexpired( $key ) ) {
			return false;
		}
		return $this->set( $key, $value, $ttl );
	}

	public function delete( string $key ): bool {
		if ( ! array_key_exists( $key, $this->store ) ) {
			return false;
		}
		unset( $this->store[ $key ], $this->expires[ $key ] );
		return true;
	}

	public function increment( string $key, int $offset = 1 ): int|false {
		$current = $this->has_unexpired( $key ) ? $this->store[ $key ] : 0;
		if ( ! is_numeric( $current ) ) {
			return false;
		}
		$next                = (int) $current + $offset;
		$this->store[ $key ] = $next;
		return $next;
	}

	public function decrement( string $key, int $offset = 1 ): int|false {
		$current = $this->has_unexpired( $key ) ? $this->store[ $key ] : 0;
		if ( ! is_numeric( $current ) ) {
			return false;
		}
		$next                = max( 0, (int) $current - $offset );
		$this->store[ $key ] = $next;
		return $next;
	}

	public function flush(): bool {
		$this->store   = array();
		$this->expires = array();
		return true;
	}

	public function name(): string {
		return 'runtime';
	}

	public function stats(): array {
		return array(
			'available' => true,
			'hits'      => $this->hits,
			'misses'    => $this->misses,
			'entries'   => count( $this->store ),
		);
	}

	private function has_unexpired( string $key ): bool {
		if ( ! array_key_exists( $key, $this->store ) ) {
			return false;
		}
		$exp = $this->expires[ $key ] ?? 0;
		if ( 0 === $exp ) {
			return true;
		}
		if ( time() < $exp ) {
			return true;
		}
		unset( $this->store[ $key ], $this->expires[ $key ] );
		return false;
	}
}
