<?php
/**
 * Store toolbar above every store page: search the shop, the mini-cart when the theme's header has none, and the
 * breadcrumb when the theme does not print one.
 *
 * Override: copy to blazing-sun/bs-store/toolbar.php in your theme. $args: breadcrumb.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-toolbar">
	<?php bs_store_template_part( 'search-form' ); ?>
	<?php if ( ! did_action( 'bs_header_actions' ) ) : ?>
		<?php bs_store_mini_cart(); ?>
	<?php endif; ?>
</div>
<?php
if ( ! bs_store_theme_shows_breadcrumbs() ) {
	bs_store_template_part( 'breadcrumb', $args );
}
