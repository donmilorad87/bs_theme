<?php
/**
 * Cache backend contract.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Backend;

/**
 * Minimal storage contract every cache backend must satisfy.
 *
 * The contract is intentionally narrow: a backend is a typed key/value
 * store with TTL and a "delete by group" primitive. Group versioning,
 * runtime caching, and the WP_Object_Cache surface live in
 * TieredObjectCache, which composes any BackendInterface implementation.
 */
interface BackendInterface {

	/**
	 * Whether the backend's underlying storage is reachable.
	 *
	 * Implementations may probe a connection (Redis), check an extension
	 * (APCu), or always return true (Runtime).
	 */
	public function is_available(): bool;

	/**
	 * Get a single value. Returns null on miss.
	 */
	public function get( string $key ): mixed;

	/**
	 * Set a single value. TTL of 0 = no expiry.
	 */
	public function set( string $key, mixed $value, int $ttl = 0 ): bool;

	/**
	 * Atomic "set only if missing".
	 */
	public function add( string $key, mixed $value, int $ttl = 0 ): bool;

	/**
	 * Atomic "set only if present".
	 */
	public function replace( string $key, mixed $value, int $ttl = 0 ): bool;

	/**
	 * Delete a single key.
	 */
	public function delete( string $key ): bool;

	/**
	 * Atomic increment. Returns the new value.
	 */
	public function increment( string $key, int $offset = 1 ): int|false;

	/**
	 * Atomic decrement. Returns the new value (clamped at 0).
	 */
	public function decrement( string $key, int $offset = 1 ): int|false;

	/**
	 * Wipe everything.
	 */
	public function flush(): bool;

	/**
	 * Lightweight backend identifier ('apcu' | 'redis' | 'memcached' | 'runtime', or the layers of a hybrid, e.g. 'runtime → apcu → redis').
	 *
	 * Used by the admin stats panel.
	 */
	public function name(): string;

	/**
	 * Free-form backend stats for the admin UI.
	 *
	 * @return array<string, mixed>
	 */
	public function stats(): array;
}
