<?php
/**
 * Short description of a product.
 *
 * Override: copy to blazing-sun/bs-store/product-summary.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( '' !== trim( (string) $args['description_short'] ) ) : ?>
	<div class="bs-store-product__short"><?php echo wp_kses( wpautop( $args['description_short'] ), \BlazingSun\Store\Service\StoreHtml::allowed( true ) ); ?></div>
<?php endif; ?>
