<?php
/**
 * CacheKey — validated, namespaced cache key.
 *
 * @package BlazingSun\ValueObjects
 */

declare(strict_types=1);

namespace BlazingSun\ValueObjects;

use InvalidArgumentException;

final class CacheKey {

	public function __construct(
		public readonly string $key,
		public readonly string $group = 'default',
	) {
		if ( '' === $key ) {
			throw new InvalidArgumentException( 'CacheKey key must not be empty' );
		}
		if ( '' === $group ) {
			throw new InvalidArgumentException( 'CacheKey group must not be empty' );
		}
		if ( strlen( $key ) > 200 ) {
			throw new InvalidArgumentException( 'CacheKey key max length is 200' );
		}
	}

	public function __toString(): string {
		return $this->group . ':' . $this->key;
	}

	public function equals( self $other ): bool {
		return $this->key === $other->key && $this->group === $other->group;
	}
}
