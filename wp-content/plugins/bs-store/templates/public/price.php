<?php
/**
 * Price block: current price, old price and discount badge. The data-bs-store-* hooks let the combination picker update it.
 *
 * Override: copy to blazing-sun/bs-store/price.php in your theme. $args: show_price, price_formatted, old_price_formatted, reduction.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $args['show_price'] ) ) {
	return;
}
?>
<p class="bs-store-price">
	<span class="screen-reader-text"><?php esc_html_e( 'Price:', 'bs-store' ); ?></span>
	<span class="bs-store-price__current" data-bs-store-price><?php echo esc_html( $args['price_formatted'] ); ?></span>
	<span class="bs-store-price__old"<?php echo '' === $args['old_price_formatted'] ? ' hidden' : ''; ?> data-bs-store-old-price-wrap>
		<span class="screen-reader-text"><?php esc_html_e( 'Regular price:', 'bs-store' ); ?></span>
		<del data-bs-store-old-price><?php echo esc_html( $args['old_price_formatted'] ); ?></del>
	</span>
	<span class="bs-store-badge bs-store-badge--reduction"<?php echo '' === $args['reduction'] ? ' hidden' : ''; ?> data-bs-store-reduction><?php echo esc_html( $args['reduction'] ); ?></span>
</p>
