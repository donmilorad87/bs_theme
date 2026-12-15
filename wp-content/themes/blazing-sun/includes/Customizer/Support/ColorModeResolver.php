<?php
/**
 * ColorModeResolver — resolves the current Customizer color-mode visibility rule.
 *
 * When the theme toggle is enabled, both light and dark controls are shown.
 * Otherwise only the active single mode's controls are rendered.
 *
 * @package BlazingSun\Customizer\Support
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Support;

final class ColorModeResolver {

	public function mode(): string {
		$toggle_enabled = get_theme_mod( 'bs_theme_toggle_enabled', true );
		if ( ! empty( $toggle_enabled ) ) {
			return 'both';
		}

		$mode = get_theme_mod( 'bs_theme_color_mode', 'light' );
		return 'dark' === $mode ? 'dark' : 'light';
	}

	public function should_show_light(): bool {
		return 'dark' !== $this->mode();
	}

	public function should_show_dark(): bool {
		return 'light' !== $this->mode();
	}
}
