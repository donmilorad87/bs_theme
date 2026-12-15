<?php
/**
 * Sidebar template tags trait.
 *
 * Static accessors over SidebarRenderer for theme templates (header.php,
 * footer.php) and the "BS Sidebar" block. Mixed into the Sidebar facade
 * class so template code can call Sidebar::render( 'left' ).
 *
 * @package BlazingSun
 */

namespace BlazingSun\Sidebar;

trait SidebarTemplateTags {

	/**
	 * Whether a side's sidebar shows on the current page (it may still be empty).
	 */
	public static function visible( string $position ): bool {
		return SidebarRenderer::instance()->visible( $position );
	}

	/**
	 * Rendered content of a side's sidebar ('' when it does not show).
	 */
	public static function content( string $position, string $fallback = '' ): string {
		return SidebarRenderer::instance()->content( $position, $fallback );
	}

	/**
	 * Accessible name of a side's sidebar.
	 */
	public static function label( string $position ): string {
		return SidebarRenderer::instance()->label( $position );
	}

	/**
	 * Print a side's sidebar.
	 */
	public static function render( string $position ): void {
		SidebarRenderer::instance()->render( $position );
	}

	/**
	 * CSS classes of the layout wrapper in the PHP templates.
	 */
	public static function layout_classes(): string {
		return SidebarRenderer::instance()->layout_classes();
	}
}
