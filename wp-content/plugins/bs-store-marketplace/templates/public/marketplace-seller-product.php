<?php
/**
 * Product form of a seller: details, price, stock, combinations, images.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-product.php in your theme.
 * $args: see marketplace-seller.php, plus product (SellerProducts::view() or null for a new one), context
 * (categories, taxes, types, groups, group_names, values), may_sell.
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\SellerFormsController;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_product = $args['product'];
$bs_store_mp_ctx     = $args['context'];
$bs_store_mp_errors  = (array) $args['form']['errors'];
$bs_store_mp_value   = static function ( string $name ) use ( $args, $bs_store_mp_product ): string {
	if ( isset( $args['form']['values'][ $name ] ) && is_scalar( $args['form']['values'][ $name ] ) ) {
		return (string) $args['form']['values'][ $name ];
	}
	if ( null === $bs_store_mp_product ) {
		return 'active' === $name ? '1' : '';
	}

	return isset( $bs_store_mp_product[ $name ] ) && is_scalar( $bs_store_mp_product[ $name ] ) ? (string) $bs_store_mp_product[ $name ] : '';
};
$bs_store_mp_field   = static function ( string $name, string $label, array $extra = array() ) use ( $bs_store_mp_value, $bs_store_mp_errors ): void {
	bs_store_template_part(
		'field',
		$extra + array(
			'name'  => $name,
			'id'    => 'bs-mp-' . $name,
			'label' => $label,
			'value' => $bs_store_mp_value( $name ),
			'error' => (string) ( $bs_store_mp_errors[ $name ] ?? '' ),
		)
	);
};
$bs_store_mp_types   = array_intersect_key(
	array(
		'standard' => __( 'A product that is shipped', 'bs-store-marketplace' ),
		'virtual'  => __( 'A virtual product (nothing is shipped)', 'bs-store-marketplace' ),
	),
	array_flip( 'both' === $bs_store_mp_ctx['types'] ? array( 'standard', 'virtual' ) : array( (string) $bs_store_mp_ctx['types'] ) )
);
$bs_store_mp_label   = static function ( array $attribute_ids ) use ( $bs_store_mp_ctx ): string {
	$parts = array();
	foreach ( $attribute_ids as $bs_store_mp_id ) {
		$group   = (int) ( $bs_store_mp_ctx['groups'][ $bs_store_mp_id ] ?? 0 );
		$parts[] = ( $bs_store_mp_ctx['group_names'][ $group ] ?? '' ) . ': ' . ( $bs_store_mp_ctx['values'][ $group ][ $bs_store_mp_id ] ?? '' );
	}

	return implode( ', ', $parts );
};
?>
<p><a href="<?php echo esc_url( bs_store_links()->page( 'seller/products' ) ); ?>"><?php esc_html_e( 'Back to my products', 'bs-store-marketplace' ); ?></a></p>
<?php if ( ! $args['may_sell'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You can add and change products once your shop is open.', 'bs-store-marketplace' ); ?></p>
<?php elseif ( array() === $bs_store_mp_ctx['categories'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'No category is open to sellers yet. Please contact us.', 'bs-store-marketplace' ); ?></p>
<?php else : ?>
	<?php if ( null !== $bs_store_mp_product && 'rejected' === $bs_store_mp_product['status'] ) : ?>
		<?php /* translators: %s: reason written by the shop. */ ?>
		<p class="bs-mp-status bs-mp-status--rejected"><?php echo esc_html( sprintf( __( 'This product was not accepted: %s Change it and save it to send it for approval again.', 'bs-store-marketplace' ), $bs_store_mp_product['status_reason'] ) ); ?></p>
	<?php elseif ( null !== $bs_store_mp_product && 'pending' === $bs_store_mp_product['status'] ) : ?>
		<p class="bs-mp-status bs-mp-status--pending"><?php esc_html_e( 'This product waits for approval before it is shown in the shop.', 'bs-store-marketplace' ); ?></p>
	<?php endif; ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
		<input type="hidden" name="action" value="bs_store_mp_product_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) ( $bs_store_mp_product['id'] ?? 0 ) ); ?>">
		<?php wp_nonce_field( SellerFormsController::NONCE ); ?>
		<fieldset class="bs-mp-form__group">
			<legend><?php esc_html_e( 'Product', 'bs-store-marketplace' ); ?></legend>
			<?php
			$bs_store_mp_field( 'name', __( 'Name', 'bs-store-marketplace' ), array( 'required' => true ) );
			$bs_store_mp_field(
				'id_category',
				__( 'Category', 'bs-store-marketplace' ),
				array(
					'type'     => 'select',
					'options'  => array( 0 => __( 'Choose a category', 'bs-store-marketplace' ) ) + $bs_store_mp_ctx['categories'],
					'required' => true,
				)
			);
			$bs_store_mp_field(
				'type',
				__( 'Kind', 'bs-store-marketplace' ),
				array(
					'type'    => 'select',
					'options' => $bs_store_mp_types,
				)
			);
			$bs_store_mp_field(
				'description_short',
				__( 'Summary', 'bs-store-marketplace' ),
				array(
					'type' => 'textarea',
					'help' => __( 'Shown next to the price, up to 800 characters.', 'bs-store-marketplace' ),
				)
			);
			$bs_store_mp_field( 'description', __( 'Description', 'bs-store-marketplace' ), array( 'type' => 'textarea' ) );
			$bs_store_mp_field(
				'active',
				__( 'Show this product in my shop', 'bs-store-marketplace' ),
				array(
					'type'    => 'checkbox',
					'checked' => '1' === $bs_store_mp_value( 'active' ),
				)
			);
			if ( ! empty( $bs_store_mp_ctx['exchange'] ) ) {
				$bs_store_mp_field(
					'exchange_open',
					__( 'Open to exchange', 'bs-store-marketplace' ),
					array(
						'type'    => 'checkbox',
						'checked' => '1' === $bs_store_mp_value( 'exchange_open' ),
						'help'    => __( 'Other sellers may offer one of their products for this one. You accept, refuse or answer each offer.', 'bs-store-marketplace' ),
					)
				);
			}
			?>
		</fieldset>
		<fieldset class="bs-mp-form__group">
			<legend><?php esc_html_e( 'Price and stock', 'bs-store-marketplace' ); ?></legend>
			<?php
			$bs_store_mp_field(
				'price',
				__( 'Price without tax', 'bs-store-marketplace' ),
				array(
					'attrs'    => array( 'inputmode' => 'decimal' ),
					'required' => true,
				)
			);
			$bs_store_mp_field(
				'id_tax_rules_group',
				__( 'Tax', 'bs-store-marketplace' ),
				array(
					'type'    => 'select',
					'options' => array( 0 => __( 'No tax', 'bs-store-marketplace' ) ) + $bs_store_mp_ctx['taxes'],
					'help'    => __( 'Customers pay the price plus this tax.', 'bs-store-marketplace' ),
				)
			);
			if ( null === $bs_store_mp_product || array() === $bs_store_mp_product['combinations'] ) {
				$bs_store_mp_field(
					'quantity',
					__( 'Quantity in stock', 'bs-store-marketplace' ),
					array(
						'type'  => 'number',
						'attrs' => array(
							'min'  => '0',
							'step' => '1',
						),
					)
				);
			}
			?>
		</fieldset>
		<?php if ( array() !== $bs_store_mp_ctx['values'] ) : ?>
			<fieldset class="bs-mp-form__group">
				<legend><?php esc_html_e( 'Combinations (sizes, colours, …)', 'bs-store-marketplace' ); ?></legend>
				<?php if ( null !== $bs_store_mp_product && array() !== $bs_store_mp_product['combinations'] ) : ?>
					<div class="bs-mp-scroll">
						<table class="bs-store-table bs-mp-table">
							<thead><tr><th scope="col"><?php esc_html_e( 'Combination', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Price change', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Quantity', 'bs-store-marketplace' ); ?></th><th scope="col"><?php esc_html_e( 'Remove', 'bs-store-marketplace' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $bs_store_mp_product['combinations'] as $bs_store_mp_combo ) : ?>
									<?php $bs_store_mp_cid = (int) $bs_store_mp_combo['id']; ?>
									<tr>
										<td><?php echo esc_html( $bs_store_mp_label( $bs_store_mp_combo['attributes'] ) ); ?></td>
										<td><?php echo esc_html( ( $args['money'] )( (float) $bs_store_mp_combo['price'] ) ); ?></td>
										<td><label class="screen-reader-text" for="bs-mp-cq-<?php echo esc_attr( (string) $bs_store_mp_cid ); ?>"><?php esc_html_e( 'Quantity', 'bs-store-marketplace' ); ?></label><input class="bs-store-input bs-mp-qty" type="number" min="0" step="1" id="bs-mp-cq-<?php echo esc_attr( (string) $bs_store_mp_cid ); ?>" name="combination_qty[<?php echo esc_attr( (string) $bs_store_mp_cid ); ?>]" value="<?php echo esc_attr( (string) $bs_store_mp_combo['quantity'] ); ?>"></td>
										<td><label><input type="checkbox" name="combination_delete[]" value="<?php echo esc_attr( (string) $bs_store_mp_cid ); ?>"> <span class="screen-reader-text"><?php esc_html_e( 'Remove', 'bs-store-marketplace' ); ?></span></label></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
				<p class="bs-store-field__help"><?php esc_html_e( 'Add a combination: choose one value in each list you need, its price change (for example 2 or -1.50) and its quantity. Once a product has combinations, its quantity is the sum of theirs.', 'bs-store-marketplace' ); ?></p>
				<?php if ( isset( $bs_store_mp_errors['combination_attributes'] ) || isset( $bs_store_mp_errors['combination_price'] ) || isset( $bs_store_mp_errors['combination_qty'] ) ) : ?>
					<p class="bs-store-notice bs-store-notice--bad" role="alert"><?php echo esc_html( (string) ( $bs_store_mp_errors['combination_attributes'] ?? $bs_store_mp_errors['combination_price'] ?? $bs_store_mp_errors['combination_qty'] ) ); ?></p>
				<?php endif; ?>
				<div class="bs-mp-form__row">
					<?php foreach ( $bs_store_mp_ctx['values'] as $bs_store_mp_group => $bs_store_mp_values ) : ?>
						<?php
						bs_store_template_part(
							'field',
							array(
								'name'    => 'combination_attributes[' . $bs_store_mp_group . ']',
								'id'      => 'bs-mp-ca-' . $bs_store_mp_group,
								'label'   => (string) ( $bs_store_mp_ctx['group_names'][ $bs_store_mp_group ] ?? '' ),
								'type'    => 'select',
								'options' => array( 0 => '—' ) + $bs_store_mp_values,
							)
						);
						?>
					<?php endforeach; ?>
					<?php
					$bs_store_mp_field( 'combination_price', __( 'Price change', 'bs-store-marketplace' ), array( 'attrs' => array( 'inputmode' => 'decimal' ) ) );
					$bs_store_mp_field(
						'combination_quantity',
						__( 'Quantity', 'bs-store-marketplace' ),
						array(
							'type'  => 'number',
							'attrs' => array(
								'min'  => '0',
								'step' => '1',
							),
						)
					);
					?>
				</div>
			</fieldset>
		<?php endif; ?>
		<fieldset class="bs-mp-form__group">
			<legend><?php esc_html_e( 'Images', 'bs-store-marketplace' ); ?></legend>
			<?php if ( null !== $bs_store_mp_product && array() !== $bs_store_mp_product['images'] ) : ?>
				<ul class="bs-mp-images">
					<?php foreach ( $bs_store_mp_product['images'] as $bs_store_mp_image ) : ?>
						<li>
							<img src="<?php echo esc_url( $bs_store_mp_image['url'] ); ?>" alt="" width="96" height="96" loading="lazy">
							<label><input type="checkbox" name="image_delete[]" value="<?php echo esc_attr( (string) $bs_store_mp_image['id'] ); ?>"> <?php esc_html_e( 'Remove', 'bs-store-marketplace' ); ?></label>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<div class="bs-store-field">
				<label class="bs-store-field__label" for="bs-mp-images"><?php esc_html_e( 'Add images', 'bs-store-marketplace' ); ?></label>
				<input class="bs-store-input" type="file" id="bs-mp-images" name="images[]" multiple accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="bs-mp-images-help bs-mp-images-error">
				<p class="bs-store-field__help" id="bs-mp-images-help"><?php esc_html_e( 'JPEG, PNG, GIF or WebP, up to 10 images. The first image is the cover.', 'bs-store-marketplace' ); ?></p>
				<p class="bs-store-field__error" id="bs-mp-images-error"<?php echo isset( $bs_store_mp_errors['images'] ) ? '' : ' hidden'; ?>><?php echo esc_html( (string) ( $bs_store_mp_errors['images'] ?? '' ) ); ?></p>
			</div>
		</fieldset>
		<p class="bs-store-account__actions"><button type="submit" class="bs-store-button"><?php esc_html_e( 'Save the product', 'bs-store-marketplace' ); ?></button></p>
	</form>
	<?php if ( null !== $bs_store_mp_product ) : ?>
		<form method="post" class="bs-mp-delete" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_mp_product_delete">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_mp_product['id'] ); ?>">
			<?php wp_nonce_field( SellerFormsController::NONCE ); ?>
			<button type="submit" class="bs-store-button bs-store-button--secondary"><?php esc_html_e( 'Delete this product', 'bs-store-marketplace' ); ?></button>
		</form>
	<?php endif; ?>
<?php endif; ?>
