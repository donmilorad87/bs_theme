<?php
/**
 * Public page of a seller's shop: banner, logo, description and the shop's products (the store's product list).
 *
 * Override: copy to blazing-sun/bs-store/marketplace-shop.php in your theme.
 * $args: title, description (HTML), logo, banner (attachment ids), and the product list keys.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-brand bs-mp-shop">
	<?php if ( (int) $args['banner'] > 0 ) : ?>
		<div class="bs-mp-shop__banner"><?php bs_store_image( (int) $args['banner'], 'large', '' ); ?></div>
	<?php endif; ?>
	<header class="bs-store-intro">
		<?php if ( (int) $args['logo'] > 0 ) : ?>
			<div class="bs-store-intro__logo"><?php bs_store_image( (int) $args['logo'], 'medium', $args['title'] ); ?></div>
		<?php endif; ?>
		<h1 class="bs-store-title"><?php echo esc_html( wp_strip_all_tags( $args['title'] ) ); ?></h1>
		<?php if ( '' !== trim( (string) $args['description'] ) ) : ?>
			<div class="bs-store-intro__text"><?php echo wp_kses_post( wpautop( $args['description'] ) ); ?></div>
		<?php endif; ?>
	</header>
	<?php bs_store_template_part( 'product-list', $args ); ?>
</div>
