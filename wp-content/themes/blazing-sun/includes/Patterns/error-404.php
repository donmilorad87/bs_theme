<?php
/**
 * Title: Error 404
 * Slug: blazing-sun/error-404
 * Categories: blazing-sun
 * Keywords: 404, error, not found, missing page
 * Description: A clean 404 error page with an SVG illustration, heading, description text, search form, and a home button.
 * Inserter: no
 */

$bs_home_url = esc_url( home_url( '/' ) );
?>
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"60px","bottom":"80px","left":"20px","right":"20px"}}},"layout":{"type":"constrained","contentSize":"640px"}} -->
<div class="wp-block-group alignfull" style="padding-top:60px;padding-right:20px;padding-bottom:80px;padding-left:20px">

<!-- wp:group {"style":{"spacing":{"blockGap":"0"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"center"}} -->
<div class="wp-block-group">

<!-- wp:image {"width":"280px","sizeSlug":"full","linkDestination":"none","align":"center","className":"bs-404-illustration"} -->
<figure class="wp-block-image aligncenter size-full bs-404-illustration" style="width:280px"><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/patterns/error-404.svg' ); ?>" alt="<?php esc_attr_e( 'Page not found illustration', 'blazing-sun' ); ?>" width="280" height="210"/></figure>
<!-- /wp:image -->

</div>
<!-- /wp:group -->

<!-- wp:group {"style":{"spacing":{"blockGap":"16px","margin":{"top":"32px"}}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"center"}} -->
<div class="wp-block-group" style="margin-top:32px">

<!-- wp:heading {"textAlign":"center","level":1,"style":{"typography":{"fontSize":"42px","fontWeight":"800","letterSpacing":"-0.02em"}}} -->
<h1 class="wp-block-heading has-text-align-center" style="font-size:42px;font-weight:800;letter-spacing:-0.02em"><?php esc_html_e( 'Page Not Found', 'blazing-sun' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","style":{"typography":{"fontSize":"17px","lineHeight":"1.7"},"color":{"text":"#64748b"}}} -->
<p class="has-text-align-center has-text-color" style="color:#64748b;font-size:17px;line-height:1.7"><?php esc_html_e( 'Sorry, the page you are looking for does not exist or has been moved. Try searching for what you need or head back to the homepage.', 'blazing-sun' ); ?></p>
<!-- /wp:paragraph -->

</div>
<!-- /wp:group -->

<!-- wp:search {"label":"<?php esc_attr_e( 'Search', 'blazing-sun' ); ?>","showLabel":false,"placeholder":"<?php esc_attr_e( 'Search this site...', 'blazing-sun' ); ?>","width":100,"widthUnit":"%","buttonText":"<?php esc_attr_e( 'Search', 'blazing-sun' ); ?>","buttonPosition":"button-inside","buttonUseIcon":true,"style":{"border":{"radius":"8px"},"spacing":{"margin":{"top":"32px"}}}} /-->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"},"style":{"spacing":{"margin":{"top":"24px"}}}} -->
<div class="wp-block-buttons" style="margin-top:24px">
<!-- wp:button {"style":{"border":{"radius":"8px"},"spacing":{"padding":{"top":"14px","bottom":"14px","left":"32px","right":"32px"}},"typography":{"fontSize":"15px","fontWeight":"600"}}} -->
<div class="wp-block-button has-custom-font-size" style="font-size:15px"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $bs_home_url ); ?>" style="border-radius:8px;padding-top:14px;padding-right:32px;padding-bottom:14px;padding-left:32px;font-weight:600"><?php esc_html_e( 'Back to Homepage', 'blazing-sun' ); ?></a></div>
<!-- /wp:button -->
</div>
<!-- /wp:buttons -->

</div>
<!-- /wp:group -->
