<?php
/**
 * Tiles of brands or suppliers.
 *
 * Override: copy to blazing-sun/bs-store/brand-tiles.php in your theme. $args: items (name, url, image, description).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<ul class="bs-store-tiles bs-store-tiles--brands">
	<?php foreach ( $args['items'] as $bs_store_item ) : ?>
		<li class="bs-store-tile">
			<a class="bs-store-tile__link" href="<?php echo esc_url( $bs_store_item['url'] ); ?>">
				<?php bs_store_image( (int) $bs_store_item['image'], 'medium', '' ); ?>
				<span class="bs-store-tile__name"><?php echo esc_html( wp_strip_all_tags( $bs_store_item['name'] ) ); ?></span>
			</a>
			<?php if ( '' !== trim( wp_strip_all_tags( $bs_store_item['description'] ) ) ) : ?>
				<div class="bs-store-tile__text"><?php echo wp_kses( $bs_store_item['description'], \BlazingSun\Store\Service\StoreHtml::allowed( true ) ); ?></div>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
