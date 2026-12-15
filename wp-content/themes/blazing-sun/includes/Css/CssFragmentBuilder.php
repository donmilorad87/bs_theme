<?php
/**
 * CssFragmentBuilder — single CSS section contributor.
 *
 * Every section of the dynamic CSS (header, footer, typography, …) is its
 * own CssFragmentBuilder. The orchestrator calls `render()` on each one
 * and concatenates the results. Builders never touch WordPress directly —
 * they depend on injected collaborators (ThemeModReader, etc.).
 *
 * @package BlazingSun\Css
 */

declare(strict_types=1);

namespace BlazingSun\Css;

interface CssFragmentBuilder {

	/**
	 * Return the CSS text contributed by this section. Must be safe to
	 * concatenate into a `<style>` block.
	 */
	public function render(): string;
}
