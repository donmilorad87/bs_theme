<?php
/**
 * Title: Shop: checkout
 * Slug: blazing-sun/shop-checkout
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"className":"bs-cols bs-cols--side","layout":{"type":"default"}} -->
<div class="wp-block-group bs-cols bs-cols--side"><!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( '1. Personal information', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: checkout personal information"},"className":"bs-slot bs-slot--checkout-customer","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--checkout-customer"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( '2. Addresses', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: checkout addresses"},"className":"bs-slot bs-slot--checkout-addresses","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--checkout-addresses"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( '3. Shipping method', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: checkout shipping method"},"className":"bs-slot bs-slot--checkout-shipping","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--checkout-shipping"></div>
<!-- /wp:group -->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( '4. Payment', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: checkout payment"},"className":"bs-slot bs-slot--checkout-payment","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--checkout-payment"></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
<!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Your order', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:group {"metadata":{"name":"Slot: checkout order summary"},"className":"bs-slot bs-slot--checkout-summary","layout":{"type":"default"}} -->
<div class="wp-block-group bs-slot bs-slot--checkout-summary"></div>
<!-- /wp:group -->
<!-- wp:pattern {"slug":"blazing-sun/shop-reassurance"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
