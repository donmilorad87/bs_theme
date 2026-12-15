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
use BlazingSun\Seo\SeoMetaHelper;

/**
 * Render bs-bc with microdata HTML. Drop-in replacement for bs_breadcrumbs().
 */
function bs_seo_breadcrumbs(): void {
	assert( class_exists( Breadcrumbs::class ), 'Breadcrumbs class must exist' );

	Breadcrumbs::instance()->render();
}

/**
 * Get breadcrumb items array.
 *
 * @return array<int, array<string, mixed>>
 */
function bs_seo_get_breadcrumb_items(): array {
	return Breadcrumbs::instance()->get_items();
}

/**
 * Get an SEO meta value with priority cascade.
 *
 * @param int    $post_id Post ID (0 for global only).
 * @param string $field   Field name without prefix.
 */
function bs_seo_get( int $post_id, string $field ): string {
	return SeoMetaHelper::get( $post_id, $field );
}
