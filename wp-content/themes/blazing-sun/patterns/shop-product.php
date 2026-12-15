<?php
/**
 * Title: Shop: product page
 * Slug: blazing-sun/shop-product
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"className":"bs-cols","layout":{"type":"default"}} -->
<div class="wp-block-group bs-cols"><!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:post-featured-image /-->
<!-- wp:group {"metadata":{"name":"Slot: product gallery"},"className":"bs-slot bs-slot--product-gallery","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-gallery"></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:post-title {"level":1,"className":"entry-title"} /-->
<!-- wp:group {"metadata":{"name":"Slot: rating summary"},"className":"bs-slot bs-slot--product-rating","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-rating"></div>
<!-- /wp:group -->
<!-- wp:group {"metadata":{"name":"Slot: product price"},"className":"bs-slot bs-slot--product-price","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-price"></div>
<!-- /wp:group -->
<!-- wp:post-excerpt /-->
<!-- wp:group {"metadata":{"name":"Slot: variants and options"},"className":"bs-slot bs-slot--product-options","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-options"></div>
<!-- /wp:group -->
<!-- wp:group {"metadata":{"name":"Slot: quantity and add to cart"},"className":"bs-slot bs-slot--product-add","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-add"></div>
<!-- /wp:group -->
<!-- wp:group {"metadata":{"name":"Slot: availability and delivery time"},"className":"bs-slot bs-slot--product-stock","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-stock"></div>
<!-- /wp:group -->
<!-- wp:pattern {"slug":"blazing-sun/shop-reassurance"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Description', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:post-content {"className":"entry-content bs-flow","layout":{"type":"default"}} /-->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Product details', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: product details (reference, features, attachments)"},"className":"bs-slot bs-slot--product-details","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-details"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Reviews', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: product reviews"},"className":"bs-slot bs-slot--product-reviews","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-reviews"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'You might also like', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: related products"},"className":"bs-slot bs-slot--product-related","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--product-related"></div>
<!-- /wp:group -->
