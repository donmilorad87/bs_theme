<?php
/**
 * Cache backend selector enum.
 *
 * Backed by a string so option storage / form submissions stay
 * stringly-typed at the boundary while internal code stays well-typed.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cache;

enum BackendMode: string {
	case Apcu      = 'apcu';
	case Redis     = 'redis';
	case Memcached = 'memcached';
	case Hybrid    = 'hybrid';
	/** No persistent cache: values live for one request only (the "None" choice). */
	case Runtime = 'runtime';

	public static function from_mixed( mixed $value ): self {
		if ( $value instanceof self ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			$normalized = strtolower( trim( $value ) );
			if ( 'none' === $normalized ) {
				return self::Runtime;
			}
			$resolved = self::tryFrom( $normalized );
			if ( null !== $resolved ) {
				return $resolved;
			}
		}
		return self::Hybrid;
	}
}
