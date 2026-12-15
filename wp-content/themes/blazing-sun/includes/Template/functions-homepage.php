<?php
/**
 * Homepage template functions — global wrapper functions.
 *
 * Thin backward-compatible wrappers that delegate to BS_Homepage.
 *
 * @package BlazingSun
 */

use BlazingSun\Template\Homepage;

/**
 * Gather hero section data for the homepage.
 *
 * @return array{hero_title: string, hero_description: string, section2_title: string, section2_desc: string}
 */
function bs_get_homepage_hero_data(): array {
	return Homepage::instance()->get_homepage_hero_data();
}

/**
 * Render image grid items HTML.
 */
function bs_render_image_grid_items(): void {
	Homepage::instance()->render_image_grid_items();
}
