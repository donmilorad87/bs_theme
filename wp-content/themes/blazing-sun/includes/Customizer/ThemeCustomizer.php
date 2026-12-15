<?php
/**
 * ThemeCustomizer — backward-compatible facade.
 *
 * The original 1,720-line god class has been decomposed into:
 *   - BlazingSun\Customizer\CustomizerService  (orchestrates section registration)
 *   - BlazingSun\Customizer\CustomizerSubscriber  (wp hook bindings)
 *   - BlazingSun\Customizer\ControlFactory  (reusable control patterns)
 *   - BlazingSun\Customizer\Support\ColorModeResolver  (light/dark visibility)
 *   - BlazingSun\Customizer\Support\PositionChoices  (position dropdown source)
 *   - BlazingSun\Customizer\Support\Sanitizer  (all sanitize_callback impls)
 *   - BlazingSun\Customizer\Section\*Section  (one class per panel/section)
 *
 * Hook registration now flows through HookRegistry via the
 * CustomizerSubscriber; this facade's constructor is a no-op so existing
 * bootstrap calls (`new ThemeCustomizer();` in functions.php) remain safe.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

final class ThemeCustomizer {

	/** No-op: hooks wired via CustomizerSubscriber. */
	public function __construct() {
	}
}
