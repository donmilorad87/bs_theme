<?php
/**
 * Template helper for themes that build their header in PHP.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'bs_mega_menu_render' ) ) {
	/**
	 * Prints the mega menu. Same output as the "BS Mega Menu" block.
	 */
	function bs_mega_menu_render(): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block output, escaped in blocks/mega-menu/render.php.
		echo do_blocks( '<!-- wp:bs/mega-menu /-->' );
	}
}
