<?php
/**
 * SEO Global Wrapper Functions
 *
 * These functions cannot be autoloaded (not in a class).
 * Required from functions.php after the autoloader.
 *
 * @package BlazingSun
 */

use BlazingSun\Seo\Breadcrumbs;

/**
 * Render bs-bc with microdata HTML. Drop-in replacement for bs_breadcrumbs().
 */
function bs_seo_breadcrumbs(): void {
	assert( class_exists( Breadcrumbs::class ), 'Breadcrumbs class must exist' );

	Breadcrumbs::instance()->render();
}
