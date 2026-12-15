<?php
/**
 * Mini-cart: link to the cart with the number of items. The number is filled in by the store script from the cart
 * API, so the page itself stays the same for every visitor (static HTML cache).
 *
 * Override: copy to blazing-sun/bs-store/mini-cart.php in your theme. $args: cart (cart page URL).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-mini-cart" data-bs-store-mini-cart>
	<a class="bs-store-mini-cart__link" href="<?php echo esc_url( $args['cart'] ); ?>" data-bs-store-cart-link>
		<svg class="bs-store-mini-cart__icon" aria-hidden="true" focusable="false" width="24" height="24" viewBox="0 0 24 24"><path fill="currentColor" d="M7 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm10 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4ZM5.2 4l.4 2H21l-2.2 8.3a2 2 0 0 1-1.9 1.5H8.3a2 2 0 0 1-2-1.6L4.1 3H2V1h3.7l.5 3Z"/></svg>
		<span class="bs-store-mini-cart__label"><?php esc_html_e( 'Cart', 'bs-store' ); ?></span>
		<span class="bs-store-mini-cart__count" data-bs-store-cart-count hidden>0</span>
	</a>
</div>
