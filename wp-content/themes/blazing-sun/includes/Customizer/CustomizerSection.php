<?php
/**
 * CustomizerSection — contract for a single Customizer panel/section registrar.
 *
 * Every `register_*_section()` method on the legacy `ThemeCustomizer` god
 * class becomes its own CustomizerSection implementation. The orchestrator
 * walks the list and calls `register()` on each.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

use WP_Customize_Manager;

interface CustomizerSection {

	public function register( WP_Customize_Manager $wp_customize ): void;
}
