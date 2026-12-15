<?php
/**
 * Redis-backed cache backend (phpredis).
 *
 * Cross-process / cross-host shared cache. Used as the L2 layer in
 * HybridBackend or as the sole backend when WORDPRESS_CACHE_BACKEND=redis.
 *
 * Connection failures degrade gracefully: every method returns false/null
 * and is_available() flips to false until the next process restart, so the
 * tiered cache can fall back to its other layers.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Backend;

use Redis;
use RedisException;

final class RedisBackend implements BackendInterface {

	private ?Redis $client = null;

	private bool $available = false;

	private int $hits = 0;

	private int $misses = 0;

	public function __construct(
		private readonly string $host = 'redis',
		private readonly int $port = 6379,
		private readonly string $password = '',
		private readonly int $database = 0,
		private readonly float $connect_timeout = 1.0,
		private readonly float $read_timeout = 1.0,
	) {
		$this->connect();
	}

	public function is_available(): bool {
		return $this->available;
	}

	public function get( string $key ): mixed {
		if ( ! $this->available || null === $this->client ) {
			return null;
		}
		try {
			$raw = $this->client->get( $key );
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return null;
		}
		if ( false === $raw ) {
			++$this->misses;
			return null;
		}
		++$this->hits;
		return $this->unserialize( $raw );
	}

	public function set( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			$payload = $this->serialize( $value );
			return $ttl > 0
				? (bool) $this->client->setex( $key, $ttl, $payload )
				: (bool) $this->client->set( $key, $payload );
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function add( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			$payload = $this->serialize( $value );
			$opts    = array( 'NX' );
			if ( $ttl > 0 ) {
				$opts['EX'] = $ttl;
			}
			return (bool) $this->client->set( $key, $payload, $opts );
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function replace( string $key, mixed $value, int $ttl = 0 ): bool {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			$payload = $this->serialize( $value );
			$opts    = array( 'XX' );
			if ( $ttl > 0 ) {
				$opts['EX'] = $ttl;
			}
			return (bool) $this->client->set( $key, $payload, $opts );
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function delete( string $key ): bool {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			return $this->client->del( $key ) > 0;
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function increment( string $key, int $offset = 1 ): int|false {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			return $this->client->incrBy( $key, $offset );
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function decrement( string $key, int $offset = 1 ): int|false {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			$result = $this->client->decrBy( $key, $offset );
			if ( $result < 0 ) {
				$this->client->set( $key, '0' );
				return 0;
			}
			return $result;
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function flush(): bool {
		if ( ! $this->available || null === $this->client ) {
			return false;
		}
		try {
			return (bool) $this->client->flushDB();
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return false;
		}
	}

	public function name(): string {
		return 'redis';
	}

	public function stats(): array {
		if ( ! $this->available || null === $this->client ) {
			return array(
				'available' => false,
				'host'      => $this->host,
				'port'      => $this->port,
			);
		}
		try {
			$info     = $this->client->info();
			$db_index = 'db' . $this->database;
			$db_info  = $info[ $db_index ] ?? '';
			$keys     = 0;
			if ( is_string( $db_info ) && preg_match( '/keys=(\d+)/', $db_info, $m ) ) {
				$keys = (int) $m[1];
			}
			return array(
				'available'      => true,
				'host'           => $this->host,
				'port'           => $this->port,
				'database'       => $this->database,
				'version'        => (string) ( $info['redis_version'] ?? 'unknown' ),
				'memory_used'    => (int) ( $info['used_memory'] ?? 0 ),
				'memory_peak'    => (int) ( $info['used_memory_peak'] ?? 0 ),
				'memory_max'     => (int) ( $info['maxmemory'] ?? 0 ),
				'keys'           => $keys,
				'hits'           => $this->hits,
				'misses'         => $this->misses,
				'server_hits'    => (int) ( $info['keyspace_hits'] ?? 0 ),
				'server_misses'  => (int) ( $info['keyspace_misses'] ?? 0 ),
				'connected_at'   => (int) ( $info['uptime_in_seconds'] ?? 0 ),
				'uptime_seconds' => (int) ( $info['uptime_in_seconds'] ?? 0 ),
			);
		} catch ( RedisException ) {
			$this->mark_unavailable();
			return array( 'available' => false );
		}
	}

	private function connect(): void {
		if ( ! extension_loaded( 'redis' ) ) {
			return;
		}
		try {
			$client = new Redis();
			$ok     = $client->connect( $this->host, $this->port, $this->connect_timeout );
			if ( ! $ok ) {
				return;
			}
			if ( '' !== $this->password ) {
				$client->auth( $this->password );
			}
			if ( $this->database > 0 ) {
				$client->select( $this->database );
			}
			$client->setOption( Redis::OPT_READ_TIMEOUT, (string) $this->read_timeout );
			$this->client    = $client;
			$this->available = true;
		} catch ( RedisException ) {
			$this->available = false;
			$this->client    = null;
		}
	}

	private function mark_unavailable(): void {
		$this->available = false;
		$this->client    = null;
	}

	/**
	 * Serialize for the Redis wire format.
	 *
	 * Scalars go raw, complex values are PHP-serialized with a marker
	 * prefix so unserialize() can detect and decode them.
	 */
	private function serialize( mixed $value ): string {
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return 's:' . (string) $value . '|' . gettype( $value );
		}
		if ( is_string( $value ) ) {
			return 'r:' . $value;
		}
		return 'p:' . serialize( $value );
	}

	private function unserialize( string $raw ): mixed {
		$prefix  = substr( $raw, 0, 2 );
		$payload = substr( $raw, 2 );
		return match ( $prefix ) {
			's:'    => $this->decode_scalar( $payload ),
			'r:'    => $payload,
			'p:'    => $this->safe_unserialize( $payload ),
			default => $raw,
		};
	}

	/**
	 * Decode a payload written by serialize() above.
	 *
	 * Wraps unserialize() in a try/finally with set_error_handler so corrupt
	 * cache entries never bubble warnings up to the caller. The error handler
	 * is restored in finally{} regardless of the outcome.
	 *
	 * @param string $payload Serialized cache payload (with 'p:' prefix removed).
	 * @return mixed
	 */
	private function safe_unserialize( string $payload ): mixed {
		if ( '' === $payload ) {
			return null;
		}
		set_error_handler( static fn(): bool => true );
		try {
			$result = unserialize( $payload, array( 'allowed_classes' => true ) );
		} finally {
			restore_error_handler();
		}
		if ( false === $result && 'b:0;' !== $payload ) {
			return null;
		}
		return $result;
	}

	private function decode_scalar( string $payload ): int|float|bool|string {
		$pipe = strrpos( $payload, '|' );
		if ( false === $pipe ) {
			return $payload;
		}
		$value = substr( $payload, 0, $pipe );
		$type  = substr( $payload, $pipe + 1 );
		return match ( $type ) {
			'integer' => (int) $value,
			'double'  => (float) $value,
			'boolean' => '1' === $value || 'true' === $value,
			default   => $value,
		};
	}
}
