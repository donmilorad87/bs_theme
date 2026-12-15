<?php
/**
 * Description of a product.
 *
 * Override: copy to blazing-sun/bs-store/product-description.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( '' !== trim( (string) $args['description'] ) ) : ?>
	<section class="bs-store-section" aria-labelledby="bs-store-description">
		<h2 class="bs-store-section__title" id="bs-store-description"><?php esc_html_e( 'Description', 'bs-store' ); ?></h2>
		<div class="bs-store-product__description"><?php echo wp_kses( wpautop( $args['description'] ), \BlazingSun\Store\Service\StoreHtml::allowed( true ) ); ?></div>
	</section>
<?php endif; ?>
