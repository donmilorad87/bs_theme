<?php
/**
 * Products of a list page: count, sort order, grid, pagination.
 *
 * Override: copy to blazing-sun/bs-store/product-list.php in your theme.
 * $args: products, total, page, pages, order, sorts, canonical, term (search only).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="bs-store-products" aria-labelledby="bs-store-products-title">
	<?php bs_store_template_part( 'product-sort', $args ); ?>
	<?php if ( array() === $args['products'] ) : ?>
		<p class="bs-store-empty"><?php esc_html_e( 'No products to show here yet.', 'bs-store' ); ?></p>
	<?php else : ?>
		<?php bs_store_template_part( 'product-grid', $args ); ?>
	<?php endif; ?>
	<?php bs_store_template_part( 'pagination', $args ); ?>
</section>
