<?php
/**
 * Add new order, step 1: the customer and the products. The cart page that follows finishes the order.
 *
 * Expects $bs_store: errors (string[]).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartRulesPage;
use BlazingSun\Store\Admin\Pages\CartsPage;
use BlazingSun\Store\Admin\Pages\ProductFields;

defined( 'ABSPATH' ) || exit;

$bs_store_customer = ProductFields::id( 'id_customer' );
/**
 * Prints one chosen customer of the customer picker.
 *
 * @param array{id:int,name:string,reference:string} $customer Customer.
 */
$bs_store_customer_item = static function ( array $customer ): void {
	printf(
		'<li data-bs-store-picker-item><input type="hidden" name="id_customer[]" value="%1$s"><span data-bs-store-picker-label>%2$s</span> <button type="button" class="button-link button-link-delete" data-bs-store-picker-remove>%3$s</button></li>',
		esc_attr( 0 === $customer['id'] ? '' : (string) $customer['id'] ),
		esc_html( '' === $customer['reference'] ? $customer['name'] : $customer['name'] . ' (' . $customer['reference'] . ')' ),
		esc_html__( 'Remove', 'bs-store' )
	);
};
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Add new order', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( CartsPage::url() ); ?>"><?php esc_html_e( 'Back to carts', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php foreach ( $bs_store['errors'] as $bs_store_error ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error" role="alert"><?php echo esc_html( $bs_store_error ); ?></div>
	<?php endforeach; ?>
	<div class="bs-admin-section">
		<p class="description"><?php esc_html_e( 'Choose the customer and the products. A cart is made for the customer; on the next page you choose the addresses, the carrier, the payment and the status, and place the order.', 'bs-store' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_new_cart">
			<?php wp_nonce_field( 'bs_store_new_cart' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="<?php echo esc_attr( $bs_store_customer ); ?>"><?php esc_html_e( 'Customer', 'bs-store' ); ?></label></th>
					<td>
						<div <?php echo CartRulesPage::customer_picker_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside customer_picker_attributes(). ?>>
							<input type="search" class="regular-text" id="<?php echo esc_attr( $bs_store_customer ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="<?php echo esc_attr( $bs_store_customer ); ?>-results" placeholder="<?php esc_attr_e( 'Type a name or e-mail address', 'bs-store' ); ?>" data-bs-store-picker-search>
							<ul class="bs-store-picker__results" id="<?php echo esc_attr( $bs_store_customer ); ?>-results" role="listbox" data-bs-store-picker-results hidden></ul>
							<ul class="bs-store-picker__chosen" data-bs-store-picker-chosen></ul>
							<template data-bs-store-picker-template>
								<?php
								$bs_store_customer_item(
									array(
										'id'        => 0,
										'name'      => '',
										'reference' => '',
									)
								);
								?>
							</template>
						</div>
					</td>
				</tr>
				<?php ProductFields::picker( __( 'Products', 'bs-store' ), 'products', array(), array( 'quantity' => 'quantities' ) ); ?>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Make the cart', 'bs-store' ); ?></button></p>
		</form>
	</div>
</div>
