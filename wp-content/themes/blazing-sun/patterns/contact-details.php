<?php
/**
 * Title: Contact: hero and details
 * Slug: blazing-sun/contact-details
 * Categories: blazing-sun
 * Keywords: contact, hero, cards
 * Description: A hero banner that uses the page's featured image, followed by three detail cards.
 *
 * @package BlazingSun
 */

?>
<!-- wp:cover {"useFeaturedImage":true,"dimRatio":50,"minHeight":320,"className":"bs-hero"} -->
<div class="wp-block-cover bs-hero" style="min-height:320px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:heading {"textAlign":"center"} -->
<h2 class="wp-block-heading has-text-align-center"><?php esc_html_e( 'We would love to hear from you', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center"><?php esc_html_e( 'Questions, feedback or a project in mind? Write to us and a real person will answer.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph --></div></div>
<!-- /wp:cover -->
<!-- wp:group {"className":"bs-grid bs-cards","layout":{"type":"default"}} -->
<div class="wp-block-group bs-grid bs-cards"><!-- wp:group {"className":"bs-card","layout":{"type":"default"}} -->
<div class="wp-block-group bs-card"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><?php esc_html_e( 'Quick replies', 'blazing-sun' ); ?></h3>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'We answer every message within two working days.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- wp:group {"className":"bs-card","layout":{"type":"default"}} -->
<div class="wp-block-group bs-card"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><?php esc_html_e( 'Corrections', 'blazing-sun' ); ?></h3>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'Spotted a mistake? Tell us what is wrong and where, and we will check and fix it.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- wp:group {"className":"bs-card","layout":{"type":"default"}} -->
<div class="wp-block-group bs-card"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><?php esc_html_e( 'Press and partnerships', 'blazing-sun' ); ?></h3>
<!-- /wp:heading -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'For media and business enquiries, use the form and mention it in your message.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
