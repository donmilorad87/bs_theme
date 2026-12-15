<?php
/**
 * Store page wrapper: the theme's header and footer around one store page.
 *
 * Override any store template by copying it to your theme as blazing-sun/bs-store/<name>.php (found with locate_template,
 * so a child theme works too). Each template gets its data as $args (see Service\StorefrontPages for the keys).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div id="bs-primary" class="content-area">
	<main id="bs-main" class="site-main bs-store bs-c">
		<?php do_action( 'bs_store_content' ); ?>
	</main>
</div>
<?php
get_footer();
