<?php
/**
 * Category page: name, image, description, subcategories, products.
 *
 * Override: copy to blazing-sun/bs-store/category.php in your theme.
 * $args: title, description (HTML), category_image, subcategories, and the product list keys (see product-list.php).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-category">
	<?php bs_store_template_part( 'store-heading', $args ); ?>
	<?php if ( array() !== $args['subcategories'] ) : ?>
		<?php
		bs_store_template_part(
			'category-tiles',
			array(
				'categories' => $args['subcategories'],
				'heading'    => __( 'Subcategories', 'bs-store' ),
			)
		);
		?>
	<?php endif; ?>
	<?php bs_store_template_part( 'product-list', $args ); ?>
</div>
