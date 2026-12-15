<?php
/**
 * WP_Object_Cache global function shims.
 *
 * Loaded by the wp-content/object-cache.php drop-in. Defines the
 * `wp_cache_*()` global functions that WordPress core, plugins, and
 * themes call. Every call delegates to the BlazingSun TieredObjectCache
 * instance held in the $wp_object_cache global, matching the contract
 * documented at https://developer.wordpress.org/reference/classes/wp_object_cache/.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

use BlazingSun\Cache\TieredObjectCache;

/**
 * Boot the cache singleton.
 */
function wp_cache_init(): void {
	global $wp_object_cache;
	if ( $wp_object_cache instanceof TieredObjectCache ) {
		return;
	}
	$config          = \BlazingSun\Cache\CacheConfig::from_env();
	$backend         = $config->build_backend();
	$wp_object_cache = new TieredObjectCache( $backend );

	/* Per-request memory only: tell WordPress the cache is not persistent, so
	 * transients (captcha answers, rate limits, …) are stored in the database. */
	if ( $backend instanceof \BlazingSun\Cache\Backend\RuntimeBackend ) {
		wp_using_ext_object_cache( false );
	}
}

/**
 * @param string|int    $key
 * @param string        $group
 * @param bool          $force
 * @param bool|null     $found
 */
function wp_cache_get( $key, $group = '', $force = false, &$found = null ): mixed {
	global $wp_object_cache;
	return $wp_object_cache->get( (string) $key, '' === $group ? 'default' : $group, (bool) $force, $found );
}

function wp_cache_set( $key, $value, $group = '', $expire = 0 ): bool {
	global $wp_object_cache;
	return $wp_object_cache->set( (string) $key, $value, '' === $group ? 'default' : $group, (int) $expire );
}

function wp_cache_add( $key, $value, $group = '', $expire = 0 ): bool {
	global $wp_object_cache;
	return $wp_object_cache->add( (string) $key, $value, '' === $group ? 'default' : $group, (int) $expire );
}

function wp_cache_replace( $key, $value, $group = '', $expire = 0 ): bool {
	global $wp_object_cache;
	return $wp_object_cache->replace( (string) $key, $value, '' === $group ? 'default' : $group, (int) $expire );
}

function wp_cache_delete( $key, $group = '' ): bool {
	global $wp_object_cache;
	return $wp_object_cache->delete( (string) $key, '' === $group ? 'default' : $group );
}

function wp_cache_incr( $key, $offset = 1, $group = '' ): int|false {
	global $wp_object_cache;
	return $wp_object_cache->increment( (string) $key, (int) $offset, '' === $group ? 'default' : $group );
}

function wp_cache_decr( $key, $offset = 1, $group = '' ): int|false {
	global $wp_object_cache;
	return $wp_object_cache->decrement( (string) $key, (int) $offset, '' === $group ? 'default' : $group );
}

function wp_cache_flush(): bool {
	global $wp_object_cache;
	return $wp_object_cache->flush();
}

function wp_cache_flush_runtime(): bool {
	/* Runtime-only flush is best-effort: rebuild the in-process layer. */
	global $wp_object_cache;
	return $wp_object_cache->flush();
}

/**
 * Group-scoped flush. Available since WP 6.1.
 */
function wp_cache_flush_group( $group ): bool {
	global $wp_object_cache;
	return $wp_object_cache->flush_group( (string) $group );
}

function wp_cache_supports( $feature ): bool {
	return in_array( (string) $feature, array( 'add_multiple', 'set_multiple', 'get_multiple', 'delete_multiple', 'flush_runtime', 'flush_group' ), true );
}

function wp_cache_close(): bool {
	global $wp_object_cache;
	return $wp_object_cache->close();
}

function wp_cache_switch_to_blog( $blog_id ): void {
	global $wp_object_cache;
	$wp_object_cache->switch_to_blog( (int) $blog_id );
}

function wp_cache_add_global_groups( $groups ): void {
	global $wp_object_cache;
	$wp_object_cache->add_global_groups( is_array( $groups ) ? $groups : array( (string) $groups ) );
}

function wp_cache_add_non_persistent_groups( $groups ): void {
	global $wp_object_cache;
	$wp_object_cache->add_non_persistent_groups( is_array( $groups ) ? $groups : array( (string) $groups ) );
}

/**
 * Bulk get. Returns array keyed by input key.
 *
 * @param array<int|string, string> $keys
 * @return array<int|string, mixed>
 */
function wp_cache_get_multiple( $keys, $group = '', $force = false ): array {
	$out = array();
	foreach ( (array) $keys as $key ) {
		$out[ $key ] = wp_cache_get( $key, $group, $force );
	}
	return $out;
}

/**
 * Bulk set.
 *
 * @param array<int|string, mixed> $items
 * @return array<int|string, bool>
 */
function wp_cache_set_multiple( $items, $group = '', $expire = 0 ): array {
	$out = array();
	foreach ( (array) $items as $key => $value ) {
		$out[ $key ] = wp_cache_set( (string) $key, $value, $group, $expire );
	}
	return $out;
}

/**
 * Bulk add.
 *
 * @param array<int|string, mixed> $items
 * @return array<int|string, bool>
 */
function wp_cache_add_multiple( $items, $group = '', $expire = 0 ): array {
	$out = array();
	foreach ( (array) $items as $key => $value ) {
		$out[ $key ] = wp_cache_add( (string) $key, $value, $group, $expire );
	}
	return $out;
}

/**
 * Bulk delete.
 *
 * @param array<int|string, string> $keys
 * @return array<int|string, bool>
 */
function wp_cache_delete_multiple( $keys, $group = '' ): array {
	$out = array();
	foreach ( (array) $keys as $key ) {
		$out[ $key ] = wp_cache_delete( $key, $group );
	}
	return $out;
}
