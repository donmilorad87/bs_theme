<?php
/**
 * Add-to-cart form. The store script sends it to the cart API and announces the result; without a quantity field one
 * minimal quantity is added.
 *
 * Override: copy to blazing-sun/bs-store/add-to-cart.php in your theme.
 * $args: id, combination (0 for none), minimal_quantity, quantity_field (bool), disabled (bool), label (optional), id_prefix,
 * customization (optional: the product's personalisation fields, printed inside the form).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether this visitor may order at all (geolocation turns it off for countries the store does not sell to); off, no
 * add-to-cart form is printed anywhere — product page, product cards, blocks.
 *
 * @param bool  $can_order Whether ordering is allowed.
 * @param array $args      The form's arguments.
 */
if ( ! apply_filters( 'bs_store_can_order', true, $args ) ) {
	return;
}

$bs_store_field_id = sanitize_html_class( (string) ( $args['id_prefix'] ?? 'bs-store' ) ) . '-qty-' . (int) $args['id'];
?>
<form class="bs-store-add" method="post" action="<?php echo esc_url( bs_store_links()->cart() ); ?>"<?php echo empty( $args['customization'] ) ? '' : ' enctype="multipart/form-data"'; ?> data-bs-store-add>
	<input type="hidden" name="id_product" value="<?php echo esc_attr( (string) (int) $args['id'] ); ?>">
	<input type="hidden" name="id_product_attribute" value="<?php echo esc_attr( (string) (int) $args['combination'] ); ?>" data-bs-store-ipa>
	<?php if ( ! empty( $args['customization'] ) ) : ?>
		<?php bs_store_template_part( 'customization', $args ); ?>
	<?php endif; ?>
	<?php if ( ! empty( $args['quantity_field'] ) ) : ?>
		<label class="bs-store-add__label" for="<?php echo esc_attr( $bs_store_field_id ); ?>"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></label>
		<input class="bs-store-add__quantity" id="<?php echo esc_attr( $bs_store_field_id ); ?>" type="number" name="quantity" inputmode="numeric" min="<?php echo esc_attr( (string) (int) $args['minimal_quantity'] ); ?>" max="9999" step="1" value="<?php echo esc_attr( (string) (int) $args['minimal_quantity'] ); ?>" data-bs-store-quantity>
		<?php if ( (int) $args['minimal_quantity'] > 1 ) : ?>
			<p class="bs-store-add__hint" data-bs-store-minimal>
				<?php
				/* translators: %d: smallest quantity that can be bought. */
				echo esc_html( sprintf( __( 'Sold in quantities of %d or more.', 'bs-store' ), (int) $args['minimal_quantity'] ) );
				?>
			</p>
		<?php endif; ?>
	<?php else : ?>
		<input type="hidden" name="quantity" value="<?php echo esc_attr( (string) (int) $args['minimal_quantity'] ); ?>" data-bs-store-quantity>
	<?php endif; ?>
	<button class="bs-store-button" type="submit"<?php echo empty( $args['disabled'] ) ? '' : ' disabled'; ?> data-bs-store-add-button>
		<?php echo esc_html( $args['label'] ?? __( 'Add to cart', 'bs-store' ) ); ?>
	</button>
</form>
