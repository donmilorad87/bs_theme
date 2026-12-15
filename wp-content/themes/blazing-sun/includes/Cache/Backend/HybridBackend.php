<?php
/**
 * Hybrid (tiered) cache backend.
 *
 * Composition: APCu (L1, in-process, fastest) + Redis (L2, cross-process,
 * shared). Read path checks L1 first; on miss, fetches from L2 and
 * promotes back to L1. Write path goes to BOTH layers so cross-process
 * invalidations take effect on the next L1 read.
 *
 * Falls back gracefully:
 * - If Redis is unreachable, behaves as APCu-only.
 * - If APCu is missing, behaves as Redis-only with no in-process layer.
 * - If both are unavailable, set/get still succeed but only against the
 *   composed RuntimeBackend (per-request scope only).
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Backend;

final class HybridBackend implements BackendInterface {

	public function __construct(
		private readonly BackendInterface $l1,
		private readonly BackendInterface $l2,
	) {}

	/**
	 * L1 (APCu) is per PHP process group. Another process (WP-CLI, cron,
	 * a second web container) only updates L2, so every L1 copy is capped
	 * to bound how long this process can serve a stale value.
	 */
	public const L1_MAX_TTL = 60;

	private function l1_ttl( int $ttl ): int {
		return $ttl > 0 ? min( $ttl, self::L1_MAX_TTL ) : self::L1_MAX_TTL;
	}

	public function is_available(): bool {
		return $this->l1->is_available() || $this->l2->is_available();
	}

	public function get( string $key ): mixed {
		$value = $this->l1->get( $key );
		if ( null !== $value ) {
			return $value;
		}
		$value = $this->l2->get( $key );
		if ( null !== $value ) {
			/* Promote to L1, capped so it cannot outlive the shared copy for long. */
			$this->l1->set( $key, $value, self::L1_MAX_TTL );
		}
		return $value;
	}

	public function set( string $key, mixed $value, int $ttl = 0 ): bool {
		$ok_l2 = $this->l2->set( $key, $value, $ttl );
		/* L2 down: L1 is the only copy, so it keeps the full TTL. */
		$ok_l1 = $this->l1->set( $key, $value, $ok_l2 ? $this->l1_ttl( $ttl ) : $ttl );
		return $ok_l1 || $ok_l2;
	}

	public function add( string $key, mixed $value, int $ttl = 0 ): bool {
		/* L2 (shared) is the source of truth for "missing" semantics. */
		$added = $this->l2->add( $key, $value, $ttl );
		if ( $added ) {
			$this->l1->set( $key, $value, $this->l1_ttl( $ttl ) );
			return true;
		}
		/* L2 unavailable — degrade to L1-only add. */
		if ( ! $this->l2->is_available() ) {
			return $this->l1->add( $key, $value, $ttl );
		}
		return false;
	}

	public function replace( string $key, mixed $value, int $ttl = 0 ): bool {
		$ok_l2 = $this->l2->replace( $key, $value, $ttl );
		if ( $ok_l2 ) {
			$this->l1->set( $key, $value, $this->l1_ttl( $ttl ) );
			return true;
		}
		if ( ! $this->l2->is_available() ) {
			return $this->l1->replace( $key, $value, $ttl );
		}
		return false;
	}

	public function delete( string $key ): bool {
		$d1 = $this->l1->delete( $key );
		$d2 = $this->l2->delete( $key );
		return $d1 || $d2;
	}

	public function increment( string $key, int $offset = 1 ): int|false {
		/* Counters live in L2 (cross-process); L1 is invalidated. */
		$result = $this->l2->increment( $key, $offset );
		if ( false !== $result ) {
			$this->l1->delete( $key );
			return $result;
		}
		return $this->l1->increment( $key, $offset );
	}

	public function decrement( string $key, int $offset = 1 ): int|false {
		$result = $this->l2->decrement( $key, $offset );
		if ( false !== $result ) {
			$this->l1->delete( $key );
			return $result;
		}
		return $this->l1->decrement( $key, $offset );
	}

	public function flush(): bool {
		$f1 = $this->l1->flush();
		$f2 = $this->l2->flush();
		return $f1 || $f2;
	}

	public function name(): string {
		return $this->l1->name() . ' → ' . $this->l2->name();
	}

	public function stats(): array {
		return array(
			'available' => $this->is_available(),
			'l1'        => $this->l1->stats(),
			'l2'        => $this->l2->stats(),
		);
	}

	public function l1(): BackendInterface {
		return $this->l1;
	}

	public function l2(): BackendInterface {
		return $this->l2;
	}
}
