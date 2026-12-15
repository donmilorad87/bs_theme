<?php
/**
 * Data sheet (features) of a product.
 *
 * Override: copy to blazing-sun/bs-store/product-features.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() !== $args['features'] ) : ?>
	<section class="bs-store-section" aria-labelledby="bs-store-features">
		<h2 class="bs-store-section__title" id="bs-store-features"><?php esc_html_e( 'Data sheet', 'bs-store' ); ?></h2>
		<table class="bs-store-table">
			<tbody>
				<?php foreach ( $args['features'] as $bs_store_feature ) : ?>
					<tr><th scope="row"><?php echo esc_html( wp_strip_all_tags( $bs_store_feature['name'] ) ); ?></th><td><?php echo esc_html( wp_strip_all_tags( $bs_store_feature['value'] ) ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
<?php endif; ?>
