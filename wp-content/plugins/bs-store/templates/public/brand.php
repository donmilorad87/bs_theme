<?php
/**
 * One brand or supplier with its products.
 *
 * Override: copy to blazing-sun/bs-store/brand.php in your theme. $args: kind, title, description (HTML), brand_image, and the product list keys.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-brand">
	<?php bs_store_template_part( 'store-heading', $args ); ?>
	<?php bs_store_template_part( 'product-list', $args ); ?>
</div>
