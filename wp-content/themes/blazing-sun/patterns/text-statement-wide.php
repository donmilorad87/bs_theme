<?php
/**
 * Title: Text Statement Wide
 * Slug: blazing-sun/text-statement-wide
 * Categories: blazing-sun, text
 * Viewport width: 1280
 * Description: The statement at band width, without the card. It has the quotation mark and one oversized line, left aligned.
 *
 * Ported from the WordPress default theme Ipsum 1.0 (GPL-2.0-or-later), with Blazing Sun colours and presets.
 *
 * @package BlazingSun
 */

?>
<!-- wp:group {"metadata":{"name":"<?php echo esc_html_x( 'Text Statement Wide', 'Name of the Text Statement Wide element', 'blazing-sun' ); ?>"},"align":"wide","style":{"spacing":{"margin":{"top":"0","bottom":"0"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide" style="margin-top:0;margin-bottom:0"><!-- wp:group {"metadata":{"name":"<?php echo esc_html_x( 'Text Statement Wide Wrapper', 'Name of the Text Statement Wide Wrapper element', 'blazing-sun' ); ?>"},"align":"wide","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"},"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)"><!-- wp:quote {"className":"is-style-plain","style":{"spacing":{"blockGap":"var:preset|spacing|30"}}} -->
<blockquote class="wp-block-quote is-style-plain"><!-- wp:paragraph {"style":{"typography":{"lineHeight":"1.2","fontStyle":"normal","fontWeight":"400"}},"fontSize":"x-large"} -->
<p class="has-x-large-font-size" style="font-style:normal;font-weight:400;line-height:1.2"><?php esc_html_e( 'Write the sentence first. The page can wait.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph --><cite><?php echo wp_kses_post( __( 'From the <a href="#">essays</a>', 'blazing-sun' ) ); ?></cite></blockquote>
<!-- /wp:quote --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
