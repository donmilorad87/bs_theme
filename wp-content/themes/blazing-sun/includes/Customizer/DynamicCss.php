<?php
/**
 * DynamicCss — backward-compatible static facade.
 *
 * The actual implementation lives in:
 *   - BlazingSun\Css\DynamicCssService    (build + cache coordination)
 *   - BlazingSun\Css\Section\*CssBuilder  (per-section CSS generation)
 *   - BlazingSun\Cache\DynamicCssCache    (transient-backed memoisation)
 *   - BlazingSun\Customizer\DynamicCssSubscriber (wp_head + customize_save_after)
 *
 * This shim is retained so external callers (AssetOptimizer::build_html, the
 * legacy `DynamicCss::boot()` in functions.php) keep working while the
 * migration to direct service access proceeds.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

use BlazingSun\Css\DynamicCssService;

final class DynamicCss {

	/**
	 * Previously registered hooks directly. Hooks are now wired through the
	 * HookRegistry → DynamicCssSubscriber. This method is preserved as a
	 * no-op so `functions.php` bootstrap keeps calling it safely.
	 */
	public static function boot(): void {
	}

	public static function output(): void {
		$subscriber = bs_container()->get( DynamicCssSubscriber::class );
		$subscriber->output();
	}

	public static function invalidate_cache(): void {
		bs_container()->get( DynamicCssService::class )->invalidate();
	}

	public static function build(): string {
		return bs_container()->get( DynamicCssService::class )->build();
	}
}
