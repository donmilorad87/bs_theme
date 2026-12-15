<?php
/**
 * Title: Search Call to Action
 * Slug: blazing-sun/cta-search
 * Categories: blazing-sun, call-to-action
 * Viewport width: 1280
 * Description: A search invitation, with a display heading over the search field.
 *
 * Ported from the WordPress default theme Ipsum 1.0 (GPL-2.0-or-later), with Blazing Sun colours and presets.
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"metadata":{"name":"<?php echo esc_html_x( 'CTA Search', 'Name of the search call to action group', 'blazing-sun' ); ?>"},"style":{"spacing":{"blockGap":"var:preset|spacing|50","padding":{"top":"var:preset|spacing|80","bottom":"var:preset|spacing|80"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--80);padding-bottom:var(--wp--preset--spacing--80)"><!-- wp:group {"metadata":{"name":"<?php echo esc_html_x( 'CTA Search Wrapper', 'Name of the group holding the search call to action heading and field', 'blazing-sun' ); ?>"},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:heading {"fontSize":"x-large"} -->
<h2 class="wp-block-heading has-x-large-font-size"><?php esc_html_e( 'Find the post you half-remember.', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:search {"label":"<?php esc_attr_e( 'Search', 'blazing-sun' ); ?>","showLabel":false,"placeholder":"<?php esc_attr_e( 'A word you remember…', 'blazing-sun' ); ?>","buttonText":"<?php esc_attr_e( 'Search', 'blazing-sun' ); ?>","ariaLabel":"<?php echo esc_attr_x( 'Posts', 'Accessible name of the search form', 'blazing-sun' ); ?>"} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
