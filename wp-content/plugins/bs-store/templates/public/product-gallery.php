<?php
/**
 * Product images: every image in the "large" type (a link opens the "thickbox" type) (only the selected one shown) and a row of thumbnails.
 * The picker script shows the images of the chosen combination.
 *
 * Override: copy to blazing-sun/bs-store/product-gallery.php in your theme. $args: title, images (id_attachment, legend).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_name = wp_strip_all_tags( $args['title'] );
?>
<div class="bs-store-gallery" data-bs-store-gallery>
	<div class="bs-store-gallery__main">
		<?php if ( array() === $args['images'] ) : ?>
			<?php bs_store_image( 0, 'large', '' ); ?>
		<?php endif; ?>
		<?php foreach ( $args['images'] as $bs_store_index => $bs_store_image ) : ?>
			<figure class="bs-store-gallery__figure" data-bs-store-image="<?php echo esc_attr( (string) $bs_store_image['id_attachment'] ); ?>"<?php echo 0 === $bs_store_index ? '' : ' hidden'; ?>>
				<?php $bs_store_zoom = bs_store_image_src( $bs_store_image['id_attachment'], 'thickbox' ); ?>
				<?php if ( null !== $bs_store_zoom ) : ?>
					<a class="bs-store-gallery__zoom" href="<?php echo esc_url( $bs_store_zoom['url'] ); ?>" target="_blank" rel="noopener">
				<?php endif; ?>
				<?php
				bs_store_image(
					$bs_store_image['id_attachment'],
					'large',
					'' !== $bs_store_image['legend'] ? $bs_store_image['legend'] : $bs_store_name,
					0 === $bs_store_index ? array(
						'loading'       => 'eager',
						'fetchpriority' => 'high',
					) : array()
				);
				?>
				<?php if ( null !== $bs_store_zoom ) : ?>
					<span class="screen-reader-text"><?php esc_html_e( 'Open the large image', 'bs-store' ); ?></span></a>
				<?php endif; ?>
			</figure>
		<?php endforeach; ?>
	</div>
	<?php if ( count( $args['images'] ) > 1 ) : ?>
		<ul class="bs-store-gallery__thumbs">
			<?php foreach ( $args['images'] as $bs_store_index => $bs_store_image ) : ?>
				<li data-bs-store-thumb-item="<?php echo esc_attr( (string) $bs_store_image['id_attachment'] ); ?>">
					<button class="bs-store-gallery__thumb" type="button" data-bs-store-thumb="<?php echo esc_attr( (string) $bs_store_image['id_attachment'] ); ?>" aria-pressed="<?php echo 0 === $bs_store_index ? 'true' : 'false'; ?>">
						<?php bs_store_image( $bs_store_image['id_attachment'], 'cart', '' ); ?>
						<span class="screen-reader-text">
							<?php
							/* translators: %d: image number. */
							echo esc_html( sprintf( __( 'Show image %d', 'bs-store' ), $bs_store_index + 1 ) );
							?>
						</span>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
