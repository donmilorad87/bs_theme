<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\ControlFactory;
use BlazingSun\Customizer\CustomizerSection;
use BlazingSun\Customizer\Support\Sanitizer;
use WP_Customize_Manager;

/**
 * TypographyPanelSection — registers the Typography panel and delegates to
 * its 5 heading-level sections + paragraph + special + web-fonts sub-sections.
 */
final class TypographyPanelSection implements CustomizerSection {

	public function __construct(
		private readonly ControlFactory $factory,
		private readonly Sanitizer $sanitizer,
		private readonly WebFontsSection $web_fonts,
		private readonly ParagraphSection $paragraph,
		private readonly SpecialSection $special,
	) {}

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_panel(
			'bs_typography_panel',
			array(
				'title'    => __( 'Typography', 'blazing-sun' ),
				'priority' => 2,
			),
		);

		$this->web_fonts->register( $wp_customize );

		/* Heading levels H1..H5, parameterised config. */
		$levels = array(
			array( 'bs_h1', 'H1', 36, '#FF6B35', '#FF8C5A', true, false, 'uppercase', 10 ),
			array( 'bs_h2', 'H2', 30, '#FF6B35', '#FF8C5A', true, false, 'uppercase', 20 ),
			array( 'bs_h3', 'H3', 24, '#FF6B35', '#FF8C5A', true, false, 'none', 30 ),
			array( 'bs_h4', 'H4', 20, '#333333', '#D0D0D0', true, false, 'none', 40 ),
			array( 'bs_h5', 'H5', 18, '#333333', '#D0D0D0', true, false, 'none', 50 ),
		);

		foreach ( $levels as $config ) {
			$heading = new HeadingLevelSection(
				$this->factory,
				$this->sanitizer,
				$config[0],
				$config[1],
				$config[2],
				$config[3],
				$config[4],
				$config[5],
				$config[6],
				$config[7],
				$config[8],
			);
			$heading->register( $wp_customize );
		}

		$this->paragraph->register( $wp_customize );
		$this->special->register( $wp_customize );
	}
}
