<?php
/**
 * Title: Shop: product list
 * Slug: blazing-sun/shop-catalog
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"className":"bs-shop-bar bs-df bs-jcsb bs-aic","layout":{"type":"default"}} -->
<div class="wp-block-group bs-shop-bar bs-df bs-jcsb bs-aic"><!-- wp:group {"metadata":{"name":"Slot: product count"},"className":"bs-slot bs-slot--shop-count","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--shop-count"></div>
<!-- /wp:group -->
<!-- wp:group {"metadata":{"name":"Slot: sort and view switch"},"className":"bs-slot bs-slot--shop-sort","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--shop-sort"></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:query {"queryId":2,"query":{"inherit":true}} -->
<div class="wp-block-query">
<!-- wp:post-template {"className":"bs-grid"} -->
<!-- wp:post-featured-image {"isLink":true} /-->
<!-- wp:post-title {"isLink":true,"level":3} /-->
<!-- wp:group {"metadata":{"name":"Slot: product price"},"className":"bs-slot bs-slot--product-price","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-price"></div>
<!-- /wp:group -->
<!-- wp:group {"metadata":{"name":"Slot: add to cart"},"className":"bs-slot bs-slot--product-add","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-add"></div>
<!-- /wp:group -->
<!-- /wp:post-template -->
<!-- wp:query-pagination -->
<!-- wp:query-pagination-previous /-->
<!-- wp:query-pagination-numbers /-->
<!-- wp:query-pagination-next /-->
<!-- /wp:query-pagination -->
<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'No products found.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results -->
</div>
<!-- /wp:query -->
