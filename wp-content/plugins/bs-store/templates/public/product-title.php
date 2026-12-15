<?php
/**
 * Product name, reference, condition, brand and the sale / online-only flags.
 *
 * Override: copy to blazing-sun/bs-store/product-title.php in your theme. $args: see Service\ProductPage::view().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<h1 class="bs-store-title"><?php echo esc_html( wp_strip_all_tags( $args['title'] ) ); ?></h1>
<dl class="bs-store-product__facts">
	<div<?php echo '' === $args['reference'] && array() === $args['picker']['combinations'] ? ' hidden' : ''; ?> data-bs-store-reference-wrap>
		<dt><?php esc_html_e( 'Reference', 'bs-store' ); ?></dt>
		<dd data-bs-store-reference><?php echo esc_html( $args['reference'] ); ?></dd>
	</div>
	<?php if ( '' !== $args['condition']['label'] ) : ?>
		<div><dt><?php esc_html_e( 'Condition', 'bs-store' ); ?></dt><dd><?php echo esc_html( $args['condition']['label'] ); ?></dd></div>
	<?php endif; ?>
	<?php if ( null !== $args['manufacturer'] ) : ?>
		<div><dt><?php esc_html_e( 'Brand', 'bs-store' ); ?></dt><dd><a href="<?php echo esc_url( $args['manufacturer']['url'] ); ?>"><?php echo esc_html( wp_strip_all_tags( $args['manufacturer']['name'] ) ); ?></a></dd></div>
	<?php endif; ?>
</dl>
<p class="bs-store-card__flags">
	<?php if ( $args['on_sale'] ) : ?>
		<span class="bs-store-badge bs-store-badge--sale"><?php esc_html_e( 'On sale!', 'bs-store' ); ?></span>
	<?php endif; ?>
	<?php if ( $args['online_only'] ) : ?>
		<span class="bs-store-badge"><?php esc_html_e( 'Online only', 'bs-store' ); ?></span>
	<?php endif; ?>
</p>
