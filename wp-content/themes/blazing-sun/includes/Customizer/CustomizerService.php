<?php
/**
 * CustomizerService — orchestrator: walks every CustomizerSection and
 * registers its panel/section/controls with WP_Customize_Manager.
 *
 * Also owns the cross-cutting "Remove built-in sections we don't use"
 * step previously baked into ThemeCustomizer::register.
 *
 * @package BlazingSun\Customizer
 */

declare(strict_types=1);

namespace BlazingSun\Customizer;

use WP_Customize_Manager;

final class CustomizerService {

	private const MAX_SECTIONS = 64;

	/**
	 * @param iterable<CustomizerSection> $sections
	 */
	public function __construct( private readonly iterable $sections ) {}

	public function filter_loaded_components( array $components ): array {
		return array_diff( $components, array( 'widgets', 'nav_menus' ) );
	}

	public function register_all( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->remove_section( 'static_front_page' );

		$wp_customize->add_panel(
			'bs_theme_panel',
			array(
				'title'    => __( 'BS Theme Settings', 'blazing-sun' ),
				'priority' => 1,
			),
		);

		$count = 0;
		foreach ( $this->sections as $section ) {
			if ( $count >= self::MAX_SECTIONS ) {
				break;
			}
			++$count;
			assert( $section instanceof CustomizerSection, 'Section must implement CustomizerSection' );
			$section->register( $wp_customize );
		}
	}
}
