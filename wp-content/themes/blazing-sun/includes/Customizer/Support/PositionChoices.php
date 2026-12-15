<?php
/**
 * PositionChoices — the 8 Customizer rendering positions.
 *
 * Single source of truth for the "where does this element render" dropdown
 * offered by ThemeToggle / LanguageSwitcher / AuthLinks / SearchBar settings.
 *
 * @package BlazingSun\Customizer\Support
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Support;

final class PositionChoices {

	/**
	 * @return array<string, string> machine key => translated label.
	 */
	public function all(): array {
		return array(
			'top_header'            => __( 'Top Header', 'blazing-sun' ),
			'header'                => __( 'Header', 'blazing-sun' ),
			'footer'                => __( 'Top Footer', 'blazing-sun' ),
			'bottom_footer'         => __( 'Bottom Footer', 'blazing-sun' ),
			'floating_top_left'     => __( 'Floating Top Left', 'blazing-sun' ),
			'floating_top_right'    => __( 'Floating Top Right', 'blazing-sun' ),
			'floating_bottom_right' => __( 'Floating Bottom Right', 'blazing-sun' ),
			'floating_bottom_left'  => __( 'Floating Bottom Left', 'blazing-sun' ),
		);
	}

	public function contains( string $value ): bool {
		return array_key_exists( $value, $this->all() );
	}
}
