<?php
/**
 * DynamicCssService — orchestrator: concatenates every CssFragmentBuilder,
 * memoises the result via DynamicCssCache.
 *
 * @package BlazingSun\Css
 */

declare(strict_types=1);

namespace BlazingSun\Css;

use BlazingSun\Cache\DynamicCssCache;

final class DynamicCssService {

	private const MAX_BUILDERS = 64;

	/**
	 * @param iterable<CssFragmentBuilder> $builders
	 */
	public function __construct(
		private readonly iterable $builders,
		private readonly DynamicCssCache $cache,
	) {}

	/**
	 * Return cached CSS if available, otherwise build + cache + return.
	 */
	public function render(): string {
		$cached = $this->cache->read();
		if ( null !== $cached ) {
			return $cached;
		}
		$fresh = $this->build();
		$this->cache->write( $fresh );
		return $fresh;
	}

	/**
	 * Build fresh CSS without touching the cache (used by integrations that
	 * need the raw output — e.g. the static cache generator).
	 */
	public function build(): string {
		$out   = '';
		$count = 0;
		foreach ( $this->builders as $builder ) {
			if ( $count >= self::MAX_BUILDERS ) {
				break;
			}
			++$count;
			assert( $builder instanceof CssFragmentBuilder, 'Builder must implement CssFragmentBuilder' );
			$out .= $builder->render();
		}
		return $out;
	}

	public function invalidate(): void {
		$this->cache->invalidate();
	}
}
