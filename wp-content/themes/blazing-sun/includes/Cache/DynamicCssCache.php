<?php
/**
 * DynamicCssCache — transient-backed cache for the dynamic CSS string.
 *
 * Wraps the WordPress transient API behind a typed read/write/invalidate
 * contract so the builder layer has one place to memoise rendered CSS
 * and the admin / customizer can invalidate without touching the key.
 *
 * @package BlazingSun\Cache
 */

declare(strict_types=1);

namespace BlazingSun\Cache;

final class DynamicCssCache {

	private const TRANSIENT_KEY = 'bs_dynamic_css';

	/**
	 * Return the cached CSS, or null when the cache is empty.
	 */
	public function read(): ?string {
		$value = get_transient( self::TRANSIENT_KEY );
		return is_string( $value ) ? $value : null;
	}

	public function write( string $css ): bool {
		return (bool) set_transient( self::TRANSIENT_KEY, $css );
	}

	public function invalidate(): void {
		delete_transient( self::TRANSIENT_KEY );
	}
}
