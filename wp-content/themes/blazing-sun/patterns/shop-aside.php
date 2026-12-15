<?php
/**
 * Title: Shop: aside (categories and filters)
 * Slug: blazing-sun/shop-aside
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Categories', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: shop category tree"},"className":"bs-slot bs-slot--shop-categories","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--shop-categories"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Filter by', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: shop filters (price, brand, attributes)"},"className":"bs-slot bs-slot--shop-filters","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--shop-filters"></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
