<?php
/**
 * Files to download for a product.
 *
 * Override: copy to blazing-sun/bs-store/product-downloads.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() !== $args['attachments'] ) : ?>
	<section class="bs-store-section" aria-labelledby="bs-store-downloads">
		<h2 class="bs-store-section__title" id="bs-store-downloads"><?php esc_html_e( 'Downloads', 'bs-store' ); ?></h2>
		<ul class="bs-store-downloads">
			<?php foreach ( $args['attachments'] as $bs_store_file ) : ?>
				<li>
					<a href="<?php echo esc_url( $bs_store_file['url'] ); ?>" download><?php echo esc_html( wp_strip_all_tags( $bs_store_file['name'] ) ); ?></a>
					<?php if ( $bs_store_file['size'] > 0 ) : ?>
						<span class="bs-store-downloads__size">(<?php echo esc_html( size_format( $bs_store_file['size'] ) ); ?>)</span>
					<?php endif; ?>
					<?php if ( '' !== $bs_store_file['description'] ) : ?>
						<p><?php echo esc_html( wp_strip_all_tags( $bs_store_file['description'] ) ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>
