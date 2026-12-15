<?php
/**
 * The two items of an exchange, side by side: what the seller gives and what they receive.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-exchange-items.php in your theme.
 * $args: mine, theirs (ExchangeCatalog::item()), other_shop.
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_items = array(
	array( __( 'You give', 'bs-store-marketplace' ), $args['mine'], '' ),
	/* translators: %s: shop name. */
	array( __( 'You receive', 'bs-store-marketplace' ), $args['theirs'], sprintf( __( 'from %s', 'bs-store-marketplace' ), $args['other_shop'] ) ),
);
?>
<ul class="bs-mp-swap">
	<?php foreach ( $bs_store_mp_items as $bs_store_mp_item ) : ?>
		<li class="bs-mp-swap__item">
			<span class="bs-mp-tile__label"><?php echo esc_html( $bs_store_mp_item[0] ); ?></span>
			<?php if ( '' !== $bs_store_mp_item[1]['image'] ) : ?>
				<img class="bs-mp-swap__image" src="<?php echo esc_url( $bs_store_mp_item[1]['image'] ); ?>" alt="" width="96" height="96" loading="lazy">
			<?php endif; ?>
			<a href="<?php echo esc_url( $bs_store_mp_item[1]['url'] ); ?>"><strong><?php echo esc_html( $bs_store_mp_item[1]['name'] ); ?></strong></a>
			<?php if ( '' !== $bs_store_mp_item[1]['variant'] ) : ?>
				<span><?php echo esc_html( $bs_store_mp_item[1]['variant'] ); ?></span>
			<?php endif; ?>
			<?php /* translators: %s: price with currency. */ ?>
			<span class="bs-mp-tile__label"><?php echo esc_html( sprintf( __( 'Price in the shop now: %s', 'bs-store-marketplace' ), $bs_store_mp_item[1]['price_formatted'] ) ); ?></span>
			<?php if ( '' !== $bs_store_mp_item[2] ) : ?>
				<span class="bs-mp-tile__label"><?php echo esc_html( $bs_store_mp_item[2] ); ?></span>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
