<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\ControlFactory;
use BlazingSun\Customizer\Support\Sanitizer;
use WP_Customize_Manager;

/**
 * HeadingLevelSection — generic h1..h5 typography section.
 *
 * Parameterised by prefix (bs_h1..bs_h5) + defaults, so Phase A emits five
 * of these via config rather than five near-duplicate classes.
 */
final class HeadingLevelSection extends AbstractSection {

	public function __construct(
		ControlFactory $factory,
		Sanitizer $sanitizer,
		private readonly string $prefix,
		private readonly string $label,
		private readonly int $size_default,
		private readonly string $color_default,
		private readonly string $color_dark_default,
		private readonly bool $bold_default,
		private readonly bool $italic_default,
		private readonly string $transform_default,
		private readonly int $priority,
	) {
		parent::__construct( $factory, $sanitizer );
	}

	public function register( WP_Customize_Manager $wp_customize ): void {
		$section_id = $this->prefix . '_section';

		$wp_customize->add_section(
			$section_id,
			array(
				/* translators: %s: heading group label (e.g. "H1"). */
				'title'    => sprintf( __( '%s Heading', 'blazing-sun' ), $this->label ),
				'panel'    => 'bs_typography_panel',
				'priority' => $this->priority,
			),
		);

		$this->factory->range( $wp_customize, $this->prefix . '_font_size', 'Font Size', $section_id, $this->size_default, 10, 80 );
		$this->factory->color_pair( $wp_customize, $this->prefix . '_color', 'Color', $section_id, $this->color_default, $this->color_dark_default );
		$this->factory->checkbox( $wp_customize, $this->prefix . '_bold', __( 'Bold', 'blazing-sun' ), $section_id, $this->bold_default );
		$this->factory->checkbox( $wp_customize, $this->prefix . '_italic', __( 'Italic', 'blazing-sun' ), $section_id, $this->italic_default );
		$this->factory->transform_select( $wp_customize, $this->prefix . '_transform', __( 'Text Transform', 'blazing-sun' ), $section_id, $this->transform_default );
	}
}
