<?php
/**
 * Cart page. The lines, totals and delivery methods are personal, so they are filled in by the store script from
 * the cart API (this page is never kept in the static HTML cache either).
 *
 * Override: copy to blazing-sun/bs-store/cart.php in your theme; keep the data-bs-store-* attributes the script uses.
 * $args: title, checkout (checkout page URL).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bs-store-cart" data-bs-store-cart-page>
	<h1 class="bs-store-title" tabindex="-1"><?php echo esc_html( $args['title'] ); ?></h1>
	<p class="bs-store-cart__status" data-bs-store-cart-status><?php esc_html_e( 'Loading your cart…', 'bs-store' ); ?></p>
	<div class="bs-store-cart__content" data-bs-store-cart-content hidden>
		<ul class="bs-store-cart__errors" data-bs-store-cart-errors role="alert" hidden></ul>
		<table class="bs-store-table bs-store-cart__table">
			<caption class="screen-reader-text"><?php esc_html_e( 'Products in your cart', 'bs-store' ); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Price each', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Remove', 'bs-store' ); ?></span></th>
				</tr>
			</thead>
			<tbody data-bs-store-cart-lines></tbody>
		</table>
		<div class="bs-store-cart__bottom">
			<fieldset class="bs-store-cart__carriers" data-bs-store-carriers hidden>
				<legend><?php esc_html_e( 'Delivery', 'bs-store' ); ?></legend>
				<div data-bs-store-carrier-list></div>
			</fieldset>
			<div class="bs-store-cart__totals">
				<form class="bs-store-voucher" data-bs-store-voucher-form novalidate>
					<label class="bs-store-field__label" for="bs-store-voucher-code"><?php esc_html_e( 'Voucher code', 'bs-store' ); ?></label>
					<div class="bs-store-voucher__row">
						<input class="bs-store-input" id="bs-store-voucher-code" name="code" type="text" maxlength="254" autocomplete="off">
						<button type="submit" class="bs-store-button bs-store-button--secondary"><?php esc_html_e( 'Apply', 'bs-store' ); ?></button>
					</div>
				</form>
				<ul class="bs-store-voucher__list" data-bs-store-vouchers aria-label="<?php esc_attr_e( 'Vouchers in your cart', 'bs-store' ); ?>" hidden></ul>
				<dl class="bs-store-totals">
					<div><dt><?php esc_html_e( 'Products', 'bs-store' ); ?></dt><dd data-bs-store-total="products"></dd></div>
					<div data-bs-store-total-row="discounts" hidden><dt><?php esc_html_e( 'Discounts', 'bs-store' ); ?></dt><dd data-bs-store-total="discounts"></dd></div>
					<div data-bs-store-total-row="shipping"><dt><?php esc_html_e( 'Delivery', 'bs-store' ); ?></dt><dd data-bs-store-total="shipping"></dd></div>
					<div data-bs-store-total-row="tax"><dt data-bs-store-tax-label><?php esc_html_e( 'Tax', 'bs-store' ); ?></dt><dd data-bs-store-total="tax"></dd></div>
					<div class="bs-store-totals__grand"><dt><?php esc_html_e( 'Total', 'bs-store' ); ?></dt><dd data-bs-store-total="total"></dd></div>
				</dl>
				<a class="bs-store-button bs-store-button--large" href="<?php echo esc_url( $args['checkout'] ); ?>" data-bs-store-checkout><?php esc_html_e( 'Proceed to checkout', 'bs-store' ); ?></a>
			</div>
		</div>
	</div>
	<p class="bs-store-cart__empty" data-bs-store-cart-empty hidden>
		<?php esc_html_e( 'Your cart is empty.', 'bs-store' ); ?>
		<a href="<?php echo esc_url( bs_store_links()->home() ); ?>"><?php esc_html_e( 'Continue shopping', 'bs-store' ); ?></a>
	</p>
</div>
