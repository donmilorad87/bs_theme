<?php
/**
 * Memcached-backed cache backend (ext-memcached).
 *
 * Cross-process shared cache, selected with the `memcached` backend mode.
 *
 * When the extension is missing or the server does not answer,
 * is_available() is false and every method returns false/null, so
 * CacheConfig falls back to the per-request RuntimeBackend.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache\Backend;

use Memcached;

final class MemcachedBackend implements BackendInterface {

	/** Memcached reads a TTL above 30 days as a Unix timestamp. */
	private const MAX_RELATIVE_TTL = 2592000;

	/** Memcached refuses keys longer than 250 bytes. */
	private const MAX_KEY_LEN = 200;

	private const TIMEOUT_MS = 1000;

	private ?Memcached $client = null;

	private int $hits = 0;

	private int $misses = 0;

	public function __construct(
		private readonly string $host = 'memcached',
		private readonly int $port = 11211,
	) {
		$this->connect();
	}

	public function is_available(): bool {
		return null !== $this->client;
	}

	public function get( string $key ): mixed {
		if ( null === $this->client ) {
			return null;
		}
		$value = $this->client->get( $this->key( $key ) );
		if ( Memcached::RES_SUCCESS !== $this->client->getResultCode() ) {
			++$this->misses;
			return null;
		}
		++$this->hits;
		return $value;
	}

	public function set( string $key, mixed $value, int $ttl = 0 ): bool {
		return null !== $this->client && $this->client->set( $this->key( $key ), $value, $this->expiry( $ttl ) );
	}

	public function add( string $key, mixed $value, int $ttl = 0 ): bool {
		return null !== $this->client && $this->client->add( $this->key( $key ), $value, $this->expiry( $ttl ) );
	}

	public function replace( string $key, mixed $value, int $ttl = 0 ): bool {
		return null !== $this->client && $this->client->replace( $this->key( $key ), $value, $this->expiry( $ttl ) );
	}

	public function delete( string $key ): bool {
		return null !== $this->client && $this->client->delete( $this->key( $key ) );
	}

	public function increment( string $key, int $offset = 1 ): int|false {
		if ( null === $this->client ) {
			return false;
		}
		/* Start from 0 when the key is missing, like the Redis backend does. */
		$this->client->add( $this->key( $key ), 0 );
		return $this->client->increment( $this->key( $key ), $offset );
	}

	public function decrement( string $key, int $offset = 1 ): int|false {
		if ( null === $this->client ) {
			return false;
		}
		$this->client->add( $this->key( $key ), 0 );
		/* Memcached itself never goes below 0. */
		return $this->client->decrement( $this->key( $key ), $offset );
	}

	public function flush(): bool {
		return null !== $this->client && $this->client->flush();
	}

	public function name(): string {
		return 'memcached';
	}

	public function stats(): array {
		$base = array(
			'available' => false,
			'extension' => class_exists( Memcached::class ),
			'host'      => $this->host,
			'port'      => $this->port,
		);
		if ( null === $this->client ) {
			return $base;
		}
		$all    = $this->client->getStats();
		$server = is_array( $all ) ? (array) reset( $all ) : array();
		return array(
			'available'     => true,
			'version'       => (string) ( $server['version'] ?? 'unknown' ),
			'keys'          => (int) ( $server['curr_items'] ?? 0 ),
			'memory_used'   => (int) ( $server['bytes'] ?? 0 ),
			'memory_max'    => (int) ( $server['limit_maxbytes'] ?? 0 ),
			'hits'          => $this->hits,
			'misses'        => $this->misses,
			'server_hits'   => (int) ( $server['get_hits'] ?? 0 ),
			'server_misses' => (int) ( $server['get_misses'] ?? 0 ),
		) + $base;
	}

	private function connect(): void {
		if ( ! class_exists( Memcached::class ) ) {
			return;
		}
		$client = new Memcached();
		$client->setOption( Memcached::OPT_CONNECT_TIMEOUT, self::TIMEOUT_MS );
		$client->setOption( Memcached::OPT_POLL_TIMEOUT, self::TIMEOUT_MS );
		$client->addServer( $this->host, $this->port );
		/* addServer() never connects, so ask for the version to learn whether the server is really there. */
		$versions = $client->getVersion();
		$version  = is_array( $versions ) ? (string) reset( $versions ) : '';
		if ( '' === $version || '255.255.255' === $version ) {
			return;
		}
		$this->client = $client;
	}

	private function key( string $key ): string {
		if ( strlen( $key ) <= self::MAX_KEY_LEN && 1 !== preg_match( '/[\s\x00-\x1f\x7f]/', $key ) ) {
			return $key;
		}
		return 'h:' . hash( 'sha256', $key );
	}

	private function expiry( int $ttl ): int {
		if ( $ttl <= 0 ) {
			return 0;
		}
		return $ttl > self::MAX_RELATIVE_TTL ? time() + $ttl : $ttl;
	}
}
