<?php
/**
 * Buy box: combination picker, the extensions' hook (BS Booking prints its form there), stock line, quantity and add-to-cart, quantity discounts.
 *
 * Override: copy to blazing-sun/bs-store/product-buy.php in your theme. $args: see Service\ProductPage::view(); bs_store_availability (false: the stock line is left out, a separate block shows it).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-buy">
	<?php if ( array() !== $args['groups'] ) : ?>
		<?php bs_store_template_part( 'combination-picker', $args ); ?>
	<?php endif; ?>
	<?php
	/**
	 * True when a store extension sells this product its own way (BS Booking: date and time instead of a
	 * quantity); the stock line and the add-to-cart form are then left out and the extension prints its
	 * own form on bs_store_product_buy.
	 */
	$bs_store_own_form = (bool) apply_filters( 'bs_store_product_replaces_cart_form', false, $args );
	// An extension's own form (BS Booking) follows the same rule as the add-to-cart form: none when ordering is off.
	if ( apply_filters( 'bs_store_can_order', true, $args ) ) {
		do_action( 'bs_store_product_buy', $args );
	}
	?>
	<?php if ( ! $bs_store_own_form && ( $args['bs_store_availability'] ?? true ) ) : ?>
		<div aria-live="polite"><?php bs_store_template_part( 'availability', $args ); ?></div>
	<?php endif; ?>
	<?php if ( $args['show_price'] && ! $bs_store_own_form ) : ?>
		<?php
		bs_store_template_part(
			'add-to-cart',
			array(
				'id'               => $args['id'],
				'combination'      => $args['default_combination'],
				'minimal_quantity' => $args['minimal_quantity'],
				'quantity_field'   => true,
				'disabled'         => ! $args['can_buy'],
				'id_prefix'        => 'bs-store-product',
				'customization'    => $args['customization'],
			)
		);
		?>
	<?php endif; ?>
	<?php if ( array() !== $args['quantity_discounts'] ) : ?>
		<?php bs_store_template_part( 'quantity-discounts', $args ); ?>
	<?php endif; ?>
</div>
