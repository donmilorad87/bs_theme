<?php
/**
 * Title: Shop: order confirmation
 * Slug: blazing-sun/shop-order-confirmation
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:group {"metadata":{"name":"Slot: order status and reference"},"className":"bs-slot bs-slot--order-status","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--order-status"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Order items', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: order items"},"className":"bs-slot bs-slot--order-items","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--order-items"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Delivery and payment', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: order delivery and payment details"},"className":"bs-slot bs-slot--order-details","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--order-details"></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
