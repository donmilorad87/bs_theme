<?php
/**
 * @package BlazingSun\Customizer\Section
 */

declare(strict_types=1);

namespace BlazingSun\Customizer\Section;

use BlazingSun\Customizer\CustomizerSection;
use WP_Customize_Manager;

/**
 * PagesPanelSection — registers the Pages panel + homepage + contact sub-sections.
 */
final class PagesPanelSection implements CustomizerSection {

	public function __construct(
		private readonly HomepageSection $homepage,
		private readonly ContactSection $contact,
	) {}

	public function register( WP_Customize_Manager $wp_customize ): void {
		$wp_customize->add_panel(
			'bs_pages_panel',
			array(
				'title'    => __( 'Pages', 'blazing-sun' ),
				'priority' => 3,
			),
		);

		$this->homepage->register( $wp_customize );
		$this->contact->register( $wp_customize );
	}
}
