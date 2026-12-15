<?php
/**
 * Title: Blog: aside
 * Slug: blazing-sun/blog-aside
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"className":"bs-flow","layout":{"type":"default"}} -->
<div class="wp-block-group bs-flow"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Latest posts', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:latest-posts {"postsToShow":5} /-->
<!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Categories', 'blazing-sun' ); ?></h2>
<!-- /wp:heading -->
<!-- wp:categories /--></div>
<!-- /wp:group -->
