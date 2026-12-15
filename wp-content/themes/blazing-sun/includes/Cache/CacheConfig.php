<?php
/**
 * Resolves cache backend configuration from env + WP options.
 *
 * Resolution order (first non-empty wins):
 *   1. Constant BS_CACHE_BACKEND (set in wp-config.php for emergency overrides)
 *   2. File wp-content/.bs-cache-backend (written by the Optimization admin tab;
 *      a file because the cache starts before the database can be read)
 *   3. ENV WORDPRESS_CACHE_BACKEND
 *   4. Default: 'hybrid'
 *
 * A chosen backend that is not installed or not reachable falls back to the
 * per-request RuntimeBackend, so the site keeps working without any cache server.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache;

use BlazingSun\Cache\Backend\ApcuBackend;
use BlazingSun\Cache\Backend\BackendInterface;
use BlazingSun\Cache\Backend\HybridBackend;
use BlazingSun\Cache\Backend\MemcachedBackend;
use BlazingSun\Cache\Backend\RedisBackend;
use BlazingSun\Cache\Backend\RuntimeBackend;

/* The BackendMode enum lives in BackendMode.php to satisfy the WPCS
 * "Only one object structure per file" rule. */

final class CacheConfig {

	private const MODE_FILE = '.bs-cache-backend';

	public function __construct(
		private readonly BackendMode $mode,
		private readonly string $redis_host,
		private readonly int $redis_port,
		private readonly string $redis_password,
		private readonly int $redis_db,
		private readonly string $memcached_host = 'memcached',
		private readonly int $memcached_port = 11211,
	) {}

	/**
	 * Where the admin UI stores the chosen backend ('' before WordPress defines WP_CONTENT_DIR).
	 */
	public static function mode_file(): string {
		return defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/' . self::MODE_FILE : '';
	}

	/**
	 * Build from env vars + (optionally) the bs_cache_backend WP option.
	 *
	 * Env-only construction is required during the object-cache.php
	 * drop-in load (the WP options API isn't ready yet). The Optimization
	 * admin tab calls from_option() once WP is bootstrapped.
	 */
	public static function from_env(): self {
		$host = (string) getenv( 'WORDPRESS_REDIS_HOST' );
		$port = (string) getenv( 'WORDPRESS_REDIS_PORT' );
		$pass = (string) getenv( 'WORDPRESS_REDIS_PASSWORD' );
		$db   = (string) getenv( 'WORDPRESS_REDIS_DB' );
		$mc_h = (string) getenv( 'WORDPRESS_MEMCACHED_HOST' );
		$mc_p = (string) getenv( 'WORDPRESS_MEMCACHED_PORT' );
		return new self(
			mode: self::resolve_mode_from_env(),
			redis_host: '' !== $host ? $host : 'redis',
			redis_port: '' !== $port ? (int) $port : 6379,
			redis_password: $pass,
			redis_db: '' !== $db ? (int) $db : 0,
			memcached_host: '' !== $mc_h ? $mc_h : 'memcached',
			memcached_port: '' !== $mc_p ? (int) $mc_p : 11211,
		);
	}

	/**
	 * Layer the Redis connection options on top of env defaults — used inside the admin UI.
	 */
	public static function from_option( self $env_default ): self {
		if ( ! function_exists( 'get_option' ) ) {
			return $env_default;
		}
		return new self(
			mode: $env_default->mode,
			redis_host: (string) get_option( 'bs_cache_redis_host', $env_default->redis_host ),
			redis_port: (int) get_option( 'bs_cache_redis_port', $env_default->redis_port ),
			redis_password: (string) get_option( 'bs_cache_redis_password', $env_default->redis_password ),
			redis_db: (int) get_option( 'bs_cache_redis_db', $env_default->redis_db ),
			memcached_host: $env_default->memcached_host,
			memcached_port: $env_default->memcached_port,
		);
	}

	public function mode(): BackendMode {
		return $this->mode;
	}

	public function redis_host(): string {
		return $this->redis_host;
	}

	public function redis_port(): int {
		return $this->redis_port;
	}

	public function redis_password(): string {
		return $this->redis_password;
	}

	public function redis_db(): int {
		return $this->redis_db;
	}

	/**
	 * Construct the backend stack matching this config.
	 *
	 * Always wraps the chosen backend in HybridBackend with a RuntimeBackend
	 * L1 unless the chosen backend is already runtime-only. This keeps a
	 * per-request memo layer regardless of which shared layer is selected,
	 * matching the behavior of the original APCu drop-in.
	 */
	public function build_backend(): BackendInterface {
		return match ( $this->mode ) {
			BackendMode::Apcu      => $this->with_runtime( new ApcuBackend() ),
			BackendMode::Redis     => $this->with_runtime( $this->make_redis() ),
			BackendMode::Memcached => $this->with_runtime( $this->make_memcached() ),
			BackendMode::Hybrid    => $this->build_hybrid(),
			BackendMode::Runtime   => new RuntimeBackend(),
		};
	}

	public function make_memcached(): MemcachedBackend {
		return new MemcachedBackend( $this->memcached_host, $this->memcached_port );
	}

	/**
	 * One shared backend behind the per-request layer, or the per-request
	 * layer alone when that backend is not installed / not reachable.
	 */
	private function with_runtime( BackendInterface $shared ): BackendInterface {
		return $shared->is_available() ? new HybridBackend( new RuntimeBackend(), $shared ) : new RuntimeBackend();
	}

	private function build_hybrid(): BackendInterface {
		$apcu  = new ApcuBackend();
		$redis = $this->make_redis();

		/* Both available: Runtime → APCu → Redis triple-tier. */
		if ( $apcu->is_available() && $redis->is_available() ) {
			$shared = new HybridBackend( $apcu, $redis );
			return new HybridBackend( new RuntimeBackend(), $shared );
		}
		return $apcu->is_available() ? $this->with_runtime( $apcu ) : $this->with_runtime( $redis );
	}

	private function make_redis(): RedisBackend {
		return new RedisBackend(
			host: $this->redis_host,
			port: $this->redis_port,
			password: $this->redis_password,
			database: $this->redis_db,
		);
	}

	private static function resolve_mode_from_env(): BackendMode {
		if ( defined( 'BS_CACHE_BACKEND' ) ) {
			return BackendMode::from_mixed( BS_CACHE_BACKEND );
		}
		$file = self::mode_file();
		if ( '' !== $file && is_readable( $file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- tiny local file, read before WP_Filesystem can exist.
			$saved = BackendMode::tryFrom( trim( (string) file_get_contents( $file ) ) );
			if ( null !== $saved ) {
				return $saved;
			}
		}
		$env = getenv( 'WORDPRESS_CACHE_BACKEND' );
		if ( false !== $env && '' !== $env ) {
			return BackendMode::from_mixed( $env );
		}
		return BackendMode::Hybrid;
	}
}
