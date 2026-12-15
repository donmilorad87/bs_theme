<?php
/**
 * Order page, full width: products (edit / add / remove), discounts, totals, refund and messages.
 * Included by order.php (same variables). Line forms sit after the table; the inputs join them with form="…".
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\ProductFields;
use BlazingSun\Store\Service\CustomizationService;

defined( 'ABSPATH' ) || exit;

$bs_store_view = $bs_store['view'];
?>
<section class="bs-admin-section" aria-labelledby="bs-store-order-products">
	<h2 id="bs-store-order-products"><?php esc_html_e( 'Products', 'bs-store' ); ?></h2>
	<div class="bs-admin-table-wrap">
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Image', 'bs-store' ); ?></span></th>
				<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Unit price (tax excl.)', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Unit price (tax incl.)', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Refunded', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'In stock', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total (tax incl.)', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
				<?php
				$bs_store_detail  = $bs_store_line['detail'];
				$bs_store_form_id = 'bs-store-line-' . $bs_store_detail->id();
				?>
				<tr>
					<td>
						<?php if ( '' !== $bs_store_line['image'] ) : ?>
							<img src="<?php echo esc_url( $bs_store_line['image'] ); ?>" alt="" width="45" height="45" loading="lazy">
						<?php endif; ?>
					</td>
					<td>
						<?php echo esc_html( (string) $bs_store_detail->get( 'product_name' ) ); ?>
						<?php if ( '' !== (string) $bs_store_detail->get( 'product_reference' ) ) : ?>
							<br><small><?php echo esc_html( __( 'Reference:', 'bs-store' ) . ' ' . $bs_store_detail->get( 'product_reference' ) ); ?></small>
						<?php endif; ?>
						<?php foreach ( $bs_store_line['customizations'] as $bs_store_custom ) : ?>
							<br><small>
								<?php echo esc_html( $bs_store_custom['name'] . ': ' ); ?>
								<?php if ( CustomizationService::TYPE_FILE === $bs_store_custom['type'] ) : ?>
									<?php $bs_store_preview = image_get_intermediate_size( (int) $bs_store_custom['value'], 'bs-store-customer' ); ?>
									<a href="<?php echo esc_url( (string) wp_get_attachment_url( (int) $bs_store_custom['value'] ) ); ?>" target="_blank" rel="noopener">
										<?php if ( is_array( $bs_store_preview ) ) : ?>
											<img src="<?php echo esc_url( (string) $bs_store_preview['url'] ); ?>" width="<?php echo esc_attr( (string) $bs_store_preview['width'] ); ?>" height="<?php echo esc_attr( (string) $bs_store_preview['height'] ); ?>" alt="" loading="lazy">
										<?php endif; ?>
										<?php esc_html_e( 'Uploaded image', 'bs-store' ); ?>
									</a>
								<?php else : ?>
									<?php echo esc_html( $bs_store_custom['value'] ); ?>
								<?php endif; ?>
							</small>
						<?php endforeach; ?>
					</td>
					<td>
						<label class="screen-reader-text" for="<?php echo esc_attr( $bs_store_form_id ); ?>-price"><?php esc_html_e( 'Unit price (tax excl.)', 'bs-store' ); ?></label>
						<input type="text" inputmode="decimal" class="small-text" id="<?php echo esc_attr( $bs_store_form_id ); ?>-price" name="unit_price" form="<?php echo esc_attr( $bs_store_form_id ); ?>" value="<?php echo esc_attr( (string) round( (float) $bs_store_detail->get( 'unit_price_tax_excl' ), 6 ) ); ?>">
					</td>
					<td><?php echo esc_html( $bs_store_money( (float) $bs_store_detail->get( 'unit_price_tax_incl' ) ) ); ?></td>
					<td>
						<label class="screen-reader-text" for="<?php echo esc_attr( $bs_store_form_id ); ?>-quantity"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></label>
						<input type="number" min="1" step="1" class="small-text" id="<?php echo esc_attr( $bs_store_form_id ); ?>-quantity" name="quantity" form="<?php echo esc_attr( $bs_store_form_id ); ?>" value="<?php echo esc_attr( (string) $bs_store_detail->get( 'product_quantity' ) ); ?>">
					</td>
					<td><?php echo esc_html( (string) $bs_store_detail->get( 'product_quantity_refunded' ) ); ?></td>
					<td><?php echo esc_html( (string) $bs_store_line['stock'] ); ?></td>
					<td><?php echo esc_html( $bs_store_money( (float) $bs_store_detail->get( 'total_price_tax_incl' ) ) ); ?></td>
					<td>
						<button type="submit" class="button" form="<?php echo esc_attr( $bs_store_form_id ); ?>" name="op" value="save"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
						<button type="submit" class="button-link button-link-delete" form="<?php echo esc_attr( $bs_store_form_id ); ?>" name="op" value="remove" data-bs-store-confirm="<?php esc_attr_e( 'Remove this product from the order?', 'bs-store' ); ?>"><?php esc_html_e( 'Remove', 'bs-store' ); ?></button>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	</div>
	<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
		<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>" id="<?php echo esc_attr( 'bs-store-line-' . $bs_store_line['detail']->id() ); ?>">
			<?php $bs_store_form( 'bs_store_order_line' ); ?>
			<input type="hidden" name="id_order_detail" value="<?php echo esc_attr( (string) $bs_store_line['detail']->id() ); ?>">
		</form>
	<?php endforeach; ?>
	<p class="description"><?php esc_html_e( 'Saving a line recomputes the taxes and totals and, while the order holds stock, takes or gives back the difference. Shipping stays as charged.', 'bs-store' ); ?></p>

	<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
		<?php $bs_store_form( 'bs_store_order_line_add' ); ?>
		<h3><?php esc_html_e( 'Add a product', 'bs-store' ); ?></h3>
		<?php // The cart rule editor's gift picker: choosing a product fills the combination list. ?>
		<table class="form-table" role="presentation" data-bs-store-gift data-bs-store-gift-url="<?php echo esc_url( admin_url( 'admin-ajax.php?action=bs_store_cart_rule_combinations' ) ); ?>" data-bs-store-gift-nonce="<?php echo esc_attr( wp_create_nonce( \BlazingSun\Store\Admin\Pages\CartRulesPage::SEARCH_NONCE ) ); ?>">
			<?php ProductFields::picker( __( 'Product', 'bs-store' ), 'product', array(), array( 'single' => true ) ); ?>
			<tr>
				<th scope="row"><label for="bs-store-line-combination"><?php esc_html_e( 'Combination', 'bs-store' ); ?></label></th>
				<td>
					<select id="bs-store-line-combination" name="id_product_attribute" data-bs-store-gift-combinations aria-describedby="bs-store-line-combination-help">
						<option value="0"><?php esc_html_e( 'Default combination', 'bs-store' ); ?></option>
					</select>
					<p class="description" id="bs-store-line-combination-help"><?php esc_html_e( 'The list fills in when you choose a product with combinations.', 'bs-store' ); ?></p>
				</td>
			</tr>
			<?php
			ProductFields::text( __( 'Quantity', 'bs-store' ), 'quantity', 1, '', 'small-text' );
			ProductFields::text( __( 'Unit price (tax excl.)', 'bs-store' ), 'unit_price', '', __( 'Leave empty for the price this customer pays today.', 'bs-store' ), 'small-text' );
			?>
		</table>
		<p><button type="submit" class="button"><?php esc_html_e( 'Add to the order', 'bs-store' ); ?></button></p>
	</form>
</section>

<div class="bs-store-order-grid">
	<section class="bs-admin-section" aria-labelledby="bs-store-order-discounts">
		<h2 id="bs-store-order-discounts"><?php esc_html_e( 'Discounts', 'bs-store' ); ?></h2>
		<?php if ( array() !== $bs_store['discounts'] ) : ?>
			<ul>
				<?php foreach ( $bs_store['discounts'] as $bs_store_discount ) : ?>
					<li>
						<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
							<?php $bs_store_form( 'bs_store_order_discount' ); ?>
							<input type="hidden" name="op" value="remove">
							<input type="hidden" name="id_order_cart_rule" value="<?php echo esc_attr( (string) $bs_store_discount->id() ); ?>">
							<?php echo esc_html( (string) $bs_store_discount->get( 'name' ) . ': -' . $bs_store_money( (float) $bs_store_discount->get( 'value' ) ) ); ?>
							<button type="submit" class="button-link button-link-delete" data-bs-store-confirm="<?php esc_attr_e( 'Remove this discount?', 'bs-store' ); ?>"><?php esc_html_e( 'Remove', 'bs-store' ); ?></button>
						</form>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
			<?php $bs_store_form( 'bs_store_order_discount' ); ?>
			<input type="hidden" name="op" value="add">
			<div class="bs-store-fieldgrid">
				<p><label for="bs-store-discount-name"><?php esc_html_e( 'Name', 'bs-store' ); ?></label>
				<input type="text" id="bs-store-discount-name" name="name" required></p>
				<p><label for="bs-store-discount-type"><?php esc_html_e( 'Type', 'bs-store' ); ?></label>
				<select id="bs-store-discount-type" name="type">
					<option value="percent"><?php esc_html_e( 'Percent of the order total', 'bs-store' ); ?></option>
					<option value="amount"><?php esc_html_e( 'Amount (tax incl.)', 'bs-store' ); ?></option>
				</select></p>
				<p><label for="bs-store-discount-value"><?php esc_html_e( 'Value', 'bs-store' ); ?></label>
				<input type="text" inputmode="decimal" id="bs-store-discount-value" name="value" required></p>
				<p class="bs-store-fieldgrid__actions"><button type="submit" class="button"><?php esc_html_e( 'Add discount', 'bs-store' ); ?></button></p>
			</div>
		</form>
	</section>

	<section class="bs-admin-section" aria-labelledby="bs-store-order-totals">
		<h2 id="bs-store-order-totals"><?php esc_html_e( 'Totals', 'bs-store' ); ?></h2>
		<table class="widefat">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Products (tax excl.)', 'bs-store' ); ?></th><td><?php echo esc_html( $bs_store_money( (float) $bs_store_order->get( 'total_products' ) ) ); ?></td></tr>
				<?php foreach ( $bs_store_view['totals'] as $bs_store_label => $bs_store_amount ) : ?>
					<tr><th scope="row"><?php echo esc_html( $bs_store_label ); ?></th><td><?php echo esc_html( $bs_store_amount ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
</div>

<section class="bs-admin-section" aria-labelledby="bs-store-order-refund">
	<h2 id="bs-store-order-refund"><?php esc_html_e( 'Refund or return products', 'bs-store' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Each makes a credit slip, emailed to the customer. Open the one you need: its quantities and options are filled in for you and can be changed.', 'bs-store' ); ?></p>
	<?php
	// thirty bees' three buttons, one form each with its own starting values (same credit slip service).
	$bs_store_refunds = array(
		'standard' => array(
			'title'   => __( 'Standard refund', 'bs-store' ),
			'help'    => __( 'Pays back everything that can still be refunded, shipping included, and puts the products back into stock.', 'bs-store' ),
			'all'     => true,
			'restock' => true,
		),
		'partial'  => array(
			'title'   => __( 'Partial refund', 'bs-store' ),
			'help'    => __( 'Pays back the quantities and shipping you choose. The products stay out of stock.', 'bs-store' ),
			'all'     => false,
			'restock' => false,
		),
		'return'   => array(
			'title'   => __( 'Return products', 'bs-store' ),
			'help'    => __( 'For products the customer sent back: choose them, they are paid back and put back into stock.', 'bs-store' ),
			'all'     => false,
			'restock' => true,
		),
	);
	?>
	<?php foreach ( $bs_store_refunds as $bs_store_kind => $bs_store_refund ) : ?>
		<details class="bs-store-refund">
			<summary><strong><?php echo esc_html( $bs_store_refund['title'] ); ?></strong></summary>
			<p class="description"><?php echo esc_html( $bs_store_refund['help'] ); ?></p>
			<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
				<?php $bs_store_form( 'bs_store_order_refund' ); ?>
				<table class="widefat striped">
					<thead><tr><th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Can still be refunded', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Quantity to refund', 'bs-store' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
							<?php
							$bs_store_detail = $bs_store_line['detail'];
							$bs_store_left   = (int) $bs_store_detail->get( 'product_quantity' ) - (int) $bs_store_detail->get( 'product_quantity_refunded' );
							$bs_store_field  = 'bs-store-refund-' . $bs_store_kind . '-' . $bs_store_detail->id();
							?>
							<tr>
								<td><label for="<?php echo esc_attr( $bs_store_field ); ?>"><?php echo esc_html( (string) $bs_store_detail->get( 'product_name' ) ); ?></label></td>
								<td><?php echo esc_html( (string) $bs_store_left ); ?></td>
								<td><input type="number" min="0" max="<?php echo esc_attr( (string) $bs_store_left ); ?>" step="1" class="small-text" id="<?php echo esc_attr( $bs_store_field ); ?>" name="refund[<?php echo esc_attr( (string) $bs_store_detail->id() ); ?>]" value="<?php echo esc_attr( (string) ( $bs_store_refund['all'] ? max( 0, $bs_store_left ) : 0 ) ); ?>" <?php disabled( $bs_store_left <= 0 ); ?>></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p>
					<label for="bs-store-refund-<?php echo esc_attr( $bs_store_kind ); ?>-shipping"><?php esc_html_e( 'Shipping to pay back (tax incl.)', 'bs-store' ); ?></label>
					<input type="text" inputmode="decimal" class="small-text" id="bs-store-refund-<?php echo esc_attr( $bs_store_kind ); ?>-shipping" name="shipping" value="<?php echo esc_attr( (string) ( $bs_store_refund['all'] ? round( $bs_store['ship_left'], 6 ) : 0 ) ); ?>" aria-describedby="bs-store-refund-<?php echo esc_attr( $bs_store_kind ); ?>-shipping-help">
					<span class="description" id="bs-store-refund-<?php echo esc_attr( $bs_store_kind ); ?>-shipping-help">
						<?php
						/* translators: %s: amount. */
						echo esc_html( sprintf( __( 'Up to %s.', 'bs-store' ), $bs_store_money( $bs_store['ship_left'] ) ) );
						?>
					</span>
				</p>
				<p>
					<label><input type="checkbox" name="restock" value="1" <?php checked( $bs_store_refund['restock'] ); ?>> <?php esc_html_e( 'Put back into stock', 'bs-store' ); ?></label><br>
					<label><input type="checkbox" name="voucher" value="1"> <?php esc_html_e( 'Give the amount as a voucher instead of paying it back', 'bs-store' ); ?></label>
				</p>
				<p><button type="submit" class="button button-primary" data-bs-store-confirm="<?php esc_attr_e( 'Make the credit slip? It is emailed to the customer.', 'bs-store' ); ?>"><?php esc_html_e( 'Make credit slip', 'bs-store' ); ?></button></p>
			</form>
		</details>
	<?php endforeach; ?>
</section>

<section class="bs-admin-section" aria-labelledby="bs-store-order-messages">
	<h2 id="bs-store-order-messages"><?php esc_html_e( 'Messages', 'bs-store' ); ?></h2>
	<?php if ( array() === $bs_store['messages'] ) : ?>
		<p><?php esc_html_e( 'No messages about this order yet.', 'bs-store' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $bs_store['messages'] as $bs_store_message ) : ?>
		<?php $bs_store_author = $bs_store_message['id_employee'] > 0 ? get_userdata( $bs_store_message['id_employee'] ) : false; ?>
		<article class="bs-admin-section">
			<p>
				<strong><?php echo esc_html( false !== $bs_store_author ? $bs_store_author->display_name : $bs_store_view['customer_name'] ); ?></strong>
				· <?php echo esc_html( $bs_store_message['date_add'] ); ?>
				<?php if ( $bs_store_message['private'] ) : ?>
					· <em><?php esc_html_e( 'Private note', 'bs-store' ); ?></em>
				<?php endif; ?>
			</p>
			<?php echo wp_kses_post( wpautop( esc_html( $bs_store_message['message'] ) ) ); ?>
		</article>
	<?php endforeach; ?>
	<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
		<?php $bs_store_form( 'bs_store_order_message' ); ?>
		<?php if ( array() !== $bs_store['predefined'] ) : ?>
			<p>
				<label for="bs-store-order-predefined"><?php esc_html_e( 'Predefined message', 'bs-store' ); ?></label>
				<select id="bs-store-order-predefined" name="id_order_message" aria-describedby="bs-store-order-predefined-help">
					<option value="0"><?php esc_html_e( 'None', 'bs-store' ); ?></option>
					<?php foreach ( $bs_store['predefined'] as $bs_store_predefined ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_store_predefined->id() ); ?>"><?php echo esc_html( (string) $bs_store_predefined->get( 'name' ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="description" id="bs-store-order-predefined-help"><?php esc_html_e( 'Sent when the text below is left empty.', 'bs-store' ); ?></span>
			</p>
		<?php endif; ?>
		<p>
			<label for="bs-store-order-message" class="screen-reader-text"><?php esc_html_e( 'Message', 'bs-store' ); ?></label>
			<textarea id="bs-store-order-message" name="message" class="large-text" rows="4"></textarea>
		</p>
		<p>
			<label><input type="checkbox" name="private" value="1"> <?php esc_html_e( 'Private note: only shop staff see it, nothing is emailed', 'bs-store' ); ?></label>
		</p>
		<p><button type="submit" class="button"><?php esc_html_e( 'Send', 'bs-store' ); ?></button></p>
	</form>
</section>
