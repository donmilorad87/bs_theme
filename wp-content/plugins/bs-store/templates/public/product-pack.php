<?php
/**
 * Contents of a pack.
 *
 * Override: copy to blazing-sun/bs-store/product-pack.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() !== $args['pack'] ) : ?>
	<section class="bs-store-section" aria-labelledby="bs-store-pack">
		<h2 class="bs-store-section__title" id="bs-store-pack"><?php esc_html_e( 'This pack contains', 'bs-store' ); ?></h2>
		<ul class="bs-store-pack">
			<?php foreach ( $args['pack'] as $bs_store_item ) : ?>
				<li>
					<?php echo esc_html( (string) (int) $bs_store_item['quantity'] ); ?> ×
					<?php if ( '' !== $bs_store_item['url'] ) : ?>
						<a href="<?php echo esc_url( $bs_store_item['url'] ); ?>"><?php echo esc_html( wp_strip_all_tags( $bs_store_item['name'] ) ); ?></a>
					<?php else : ?>
						<?php echo esc_html( wp_strip_all_tags( $bs_store_item['name'] ) ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
