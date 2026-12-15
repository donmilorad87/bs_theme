<?php
/**
 * Grid of product cards.
 *
 * Override: copy to blazing-sun/bs-store/product-grid.php in your theme. $args: products (cards).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<ul class="bs-store-grid">
	<?php
	foreach ( (array) $args['products'] as $bs_store_card ) {
		bs_store_template_part( 'product-card', $bs_store_card );
	}
	?>
</ul>
