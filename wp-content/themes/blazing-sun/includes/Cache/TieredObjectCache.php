<?php
/**
 * WP_Object_Cache implementation that delegates to a BackendInterface.
 *
 * Mirrors the same key-namespacing scheme as the previous APCu drop-in:
 *   wp_{salt}:{blog_id}:{group}:v{group_version}:{key}
 *
 * Group versions are stored at:
 *   wp_{salt}:gv:{group}
 *
 * Bumping a group version invalidates every key in that group without
 * iterating Redis/APCu — a constant-time flush_group().
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache;

use BlazingSun\Cache\Backend\BackendInterface;

final class TieredObjectCache {

	/** @var array<string, true> Groups that should never persist (per-request only). */
	private array $non_persistent_groups = array(
		'comment'     => true,
		'counts'      => true,
		'plugins'     => true,
		'themes'      => true,
		'bs_volatile' => true,
	);

	/** @var array<string, true> Groups shared across all sites (no blog-id prefix). */
	private array $global_groups = array(
		'users'            => true,
		'userlogins'       => true,
		'usermeta'         => true,
		'user_meta'        => true,
		'site-transient'   => true,
		'site-options'     => true,
		'site-lookup'      => true,
		'blog-lookup'      => true,
		'blog-details'     => true,
		'rss'              => true,
		'global-posts'     => true,
		'blog-id-cache'    => true,
		'networks'         => true,
		'sites'            => true,
		'site-details'     => true,
		'blog_meta'        => true,
		'bs_seo_sitemaps'  => true,
		'bs_seo_schemas'   => true,
		'bs_translations'  => true,
		'bs_assets_inline' => true,
	);

	/** @var array<string, mixed> Per-request memo for non-persistent groups. */
	private array $non_persistent_store = array();

	/** @var array<string, int> Memoized group versions for this request. */
	private array $group_versions = array();

	private readonly string $key_salt;

	private readonly int $blog_id;

	public function __construct(
		private readonly BackendInterface $backend,
	) {
		$this->key_salt = defined( 'WP_CACHE_KEY_SALT' ) ? (string) WP_CACHE_KEY_SALT : 'bs_';
		$this->blog_id  = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
	}

	public function backend(): BackendInterface {
		return $this->backend;
	}

	public function add_global_groups( array $groups ): void {
		foreach ( $groups as $g ) {
			$this->global_groups[ (string) $g ] = true;
		}
	}

	public function add_non_persistent_groups( array $groups ): void {
		foreach ( $groups as $g ) {
			$this->non_persistent_groups[ (string) $g ] = true;
		}
	}

	public function get( string $key, string $group = 'default', bool $force = false, ?bool &$found = null ): mixed {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			$found = array_key_exists( $ns, $this->non_persistent_store );
			return $found ? $this->non_persistent_store[ $ns ] : false;
		}
		$value = $this->backend->get( $ns );
		if ( null === $value ) {
			$found = false;
			return false;
		}
		$found = true;
		return $value;
	}

	public function set( string $key, mixed $value, string $group = 'default', int $expire = 0 ): bool {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			$this->non_persistent_store[ $ns ] = $value;
			return true;
		}
		return $this->backend->set( $ns, $value, max( 0, $expire ) );
	}

	public function add( string $key, mixed $value, string $group = 'default', int $expire = 0 ): bool {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			if ( array_key_exists( $ns, $this->non_persistent_store ) ) {
				return false;
			}
			$this->non_persistent_store[ $ns ] = $value;
			return true;
		}
		return $this->backend->add( $ns, $value, max( 0, $expire ) );
	}

	public function replace( string $key, mixed $value, string $group = 'default', int $expire = 0 ): bool {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			if ( ! array_key_exists( $ns, $this->non_persistent_store ) ) {
				return false;
			}
			$this->non_persistent_store[ $ns ] = $value;
			return true;
		}
		return $this->backend->replace( $ns, $value, max( 0, $expire ) );
	}

	public function delete( string $key, string $group = 'default' ): bool {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			if ( ! array_key_exists( $ns, $this->non_persistent_store ) ) {
				return false;
			}
			unset( $this->non_persistent_store[ $ns ] );
			return true;
		}
		return $this->backend->delete( $ns );
	}

	public function increment( string $key, int $offset = 1, string $group = 'default' ): int|false {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			$current = $this->non_persistent_store[ $ns ] ?? 0;
			if ( ! is_numeric( $current ) ) {
				return false;
			}
			$next                              = (int) $current + $offset;
			$this->non_persistent_store[ $ns ] = $next;
			return $next;
		}
		return $this->backend->increment( $ns, $offset );
	}

	public function decrement( string $key, int $offset = 1, string $group = 'default' ): int|false {
		$ns = $this->ns( $key, $group );
		if ( $this->is_non_persistent( $group ) ) {
			$current = $this->non_persistent_store[ $ns ] ?? 0;
			if ( ! is_numeric( $current ) ) {
				return false;
			}
			$next                              = max( 0, (int) $current - $offset );
			$this->non_persistent_store[ $ns ] = $next;
			return $next;
		}
		return $this->backend->decrement( $ns, $offset );
	}

	public function flush(): bool {
		$this->non_persistent_store = array();
		$this->group_versions       = array();
		return $this->backend->flush();
	}

	/**
	 * Constant-time flush by group: bumps the group version pointer.
	 */
	public function flush_group( string $group ): bool {
		if ( $this->is_non_persistent( $group ) ) {
			$prefix = $this->non_persistent_prefix( $group );
			foreach ( array_keys( $this->non_persistent_store ) as $key ) {
				if ( str_starts_with( (string) $key, $prefix ) ) {
					unset( $this->non_persistent_store[ $key ] );
				}
			}
			return true;
		}
		$gv_key = $this->group_version_key( $group );
		$result = $this->backend->increment( $gv_key );
		if ( false === $result ) {
			$this->backend->set( $gv_key, 1 );
			$result = 1;
		}
		$this->group_versions[ $group ] = $result;
		return true;
	}

	public function close(): bool {
		return true;
	}

	public function switch_to_blog( int $blog_id ): void {
		// Blog ID is currently captured at construction; multisite hot-switch
		// would require rebuilding the cache instance. Document and no-op.
		unset( $blog_id );
	}

	private function is_non_persistent( string $group ): bool {
		return isset( $this->non_persistent_groups[ $group ] );
	}

	private function is_global( string $group ): bool {
		return isset( $this->global_groups[ $group ] );
	}

	private function ns( string $key, string $group ): string {
		$group = '' === $group ? 'default' : $group;
		$bid   = $this->is_global( $group ) ? '0' : (string) $this->blog_id;
		$ver   = $this->group_version( $group );
		return 'wp_' . $this->key_salt . ':' . $bid . ':' . $group . ':v' . $ver . ':' . $key;
	}

	private function non_persistent_prefix( string $group ): string {
		$bid = $this->is_global( $group ) ? '0' : (string) $this->blog_id;
		return 'wp_' . $this->key_salt . ':' . $bid . ':' . $group . ':';
	}

	private function group_version_key( string $group ): string {
		return 'wp_' . $this->key_salt . ':gv:' . $group;
	}

	private function group_version( string $group ): int {
		if ( isset( $this->group_versions[ $group ] ) ) {
			return $this->group_versions[ $group ];
		}
		$value                          = $this->backend->get( $this->group_version_key( $group ) );
		$version                        = is_int( $value ) ? $value : 1;
		$this->group_versions[ $group ] = $version;
		return $version;
	}
}
