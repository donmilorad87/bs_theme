<?php
/**
 * Title: Blog: post list
 * Slug: blazing-sun/blog-loop
 * Categories: blazing-sun
 * Inserter: no
 *
 * @package BlazingSun
 */

?>
<!-- wp:query {"queryId":1,"query":{"inherit":true}} -->
<div class="wp-block-query">
<!-- wp:post-template {"className":"bs-posts"} -->
<!-- wp:post-featured-image {"isLink":true} /-->
<!-- wp:post-title {"isLink":true,"className":"entry-title"} /-->
<!-- wp:group {"className":"bs-trust bs-df bs-aic bs-fww","layout":{"type":"default"}} -->
<div class="wp-block-group bs-trust bs-df bs-aic bs-fww"><!-- wp:post-author-name {"isLink":true} /-->
<!-- wp:post-date /--></div>
<!-- /wp:group -->
<!-- wp:post-excerpt /-->
<!-- /wp:post-template -->
<!-- wp:query-pagination -->
<!-- wp:query-pagination-previous /-->
<!-- wp:query-pagination-numbers /-->
<!-- wp:query-pagination-next /-->
<!-- /wp:query-pagination -->
<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p><?php esc_html_e( 'Nothing here yet.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results -->
</div>
<!-- /wp:query -->
