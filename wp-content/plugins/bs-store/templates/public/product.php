<?php
/**
 * Product page.
 *
 * Override: copy to blazing-sun/bs-store/product.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<article class="bs-store-product" data-bs-store-product>
	<div class="bs-store-product__top">
		<?php bs_store_template_part( 'product-gallery', $args ); ?>
		<div class="bs-store-product__summary">
			<?php bs_store_template_part( 'product-title', $args ); ?>
			<?php bs_store_template_part( 'product-summary', $args ); ?>
			<?php bs_store_template_part( 'price', $args ); ?>
			<?php bs_store_template_part( 'product-buy', $args ); ?>
		</div>
	</div>
	<?php bs_store_template_part( 'product-details', $args ); ?>
	<?php bs_store_template_part( 'product-combinations', $args ); ?>
</article>
