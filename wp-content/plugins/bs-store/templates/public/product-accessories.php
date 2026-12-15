<?php
/**
 * Accessories of a product ("You may also like").
 *
 * Override: copy to blazing-sun/bs-store/product-accessories.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() !== $args['accessories'] ) : ?>
	<section class="bs-store-section" aria-labelledby="bs-store-accessories">
		<h2 class="bs-store-section__title" id="bs-store-accessories"><?php esc_html_e( 'You may also like', 'bs-store' ); ?></h2>
		<?php bs_store_template_part( 'product-grid', array( 'products' => $args['accessories'] ) ); ?>
	</section>
<?php endif; ?>
