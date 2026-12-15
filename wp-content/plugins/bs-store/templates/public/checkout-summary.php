<?php
/**
 * Checkout section: the cart (read only), what stops the order, vouchers.
 *
 * $args: see Service\CheckoutPages::checkout().
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_summary = (array) $args['summary'];
$bs_store_totals  = (array) $bs_store_summary['totals'];
$bs_store_form    = (array) $args['form'];
$bs_store_code    = 'voucher_add' === $bs_store_form['action'] ? (string) ( $bs_store_form['errors']['code'] ?? '' ) : '';
?>
<h2 class="bs-store-section__title" id="bs-store-checkout-summary-title"><?php esc_html_e( 'Your order', 'bs-store' ); ?></h2>

<?php if ( array() !== $args['cart_errors'] ) : ?>
	<ul class="bs-store-cart__errors" role="alert">
		<?php foreach ( $args['cart_errors'] as $bs_store_error ) : ?>
			<li><?php echo esc_html( (string) $bs_store_error ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<table class="bs-store-table bs-store-summary">
	<caption class="screen-reader-text"><?php esc_html_e( 'Products in your order', 'bs-store' ); ?></caption>
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( (array) $bs_store_summary['items'] as $bs_store_item ) : ?>
			<tr>
				<td>
					<a href="<?php echo esc_url( (string) $bs_store_item['url'] ); ?>"><?php echo esc_html( (string) $bs_store_item['name'] ); ?></a>
					<?php if ( '' !== (string) ( $bs_store_item['attributes'] ?? '' ) ) : ?>
						<span class="bs-store-line__attributes"><?php echo esc_html( (string) $bs_store_item['attributes'] ); ?></span>
					<?php endif; ?>
					<?php foreach ( (array) ( $bs_store_item['customizations'] ?? array() ) as $bs_store_custom ) : ?>
						<span class="bs-store-line__custom"><?php echo esc_html( $bs_store_custom['name'] . ': ' . $bs_store_custom['value'] ); ?></span>
					<?php endforeach; ?>
				</td>
				<td><?php echo esc_html( (string) $bs_store_item['quantity'] ); ?></td>
				<td><?php echo esc_html( (string) $bs_store_item['total_formatted'] ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<p><a href="<?php echo esc_url( $args['cart_url'] ); ?>"><?php esc_html_e( 'Change the products in your cart', 'bs-store' ); ?></a></p>

<dl class="bs-store-totals">
	<div><dt><?php esc_html_e( 'Products', 'bs-store' ); ?></dt><dd><?php echo esc_html( (string) $bs_store_totals['products_formatted'] ); ?></dd></div>
	<?php foreach ( $args['vouchers'] as $bs_store_voucher ) : ?>
		<div>
			<dt><?php echo esc_html( '' !== $bs_store_voucher['name'] ? $bs_store_voucher['name'] : $bs_store_voucher['code'] ); ?></dt>
			<dd>
				<?php echo esc_html( '-' . $bs_store_voucher['value_formatted'] ); ?>
				<form method="post" class="bs-store-inline-form" data-bs-store-form="checkout/voucher_remove">
					<?php
					bs_store_template_part(
						'form-hidden',
						array(
							'action' => 'voucher_remove',
							'form'   => $bs_store_form,
						)
					);
					?>
					<input type="hidden" name="id_cart_rule" value="<?php echo esc_attr( (string) $bs_store_voucher['id_cart_rule'] ); ?>">
					<input type="hidden" name="step" value="summary">
					<?php /* translators: %s: voucher name. */ ?>
					<button type="submit" class="bs-store-line__remove" aria-label="<?php echo esc_attr( sprintf( __( 'Remove voucher %s', 'bs-store' ), '' !== $bs_store_voucher['name'] ? $bs_store_voucher['name'] : $bs_store_voucher['code'] ) ); ?>"><?php esc_html_e( 'Remove', 'bs-store' ); ?></button>
				</form>
			</dd>
		</div>
	<?php endforeach; ?>
	<?php if ( empty( $args['facts']['is_virtual'] ) ) : ?>
		<div><dt><?php esc_html_e( 'Delivery', 'bs-store' ); ?></dt><dd><?php echo esc_html( (string) $bs_store_totals['shipping_formatted'] ); ?></dd></div>
	<?php endif; ?>
	<div><dt><?php esc_html_e( 'Tax', 'bs-store' ); ?></dt><dd><?php echo esc_html( (string) $bs_store_totals['tax_formatted'] ); ?></dd></div>
	<div class="bs-store-totals__grand"><dt><?php esc_html_e( 'Total', 'bs-store' ); ?></dt><dd><?php echo esc_html( (string) $bs_store_totals['total_formatted'] ); ?></dd></div>
</dl>

<form method="post" class="bs-store-form bs-store-voucher" data-bs-store-form="checkout/voucher_add" novalidate>
	<?php
	bs_store_template_part(
		'form-hidden',
		array(
			'action' => 'voucher_add',
			'form'   => $bs_store_form,
		)
	);
	?>
	<input type="hidden" name="step" value="summary">
	<?php
	bs_store_template_part(
		'field',
		array(
			'name'  => 'code',
			'id'    => 'bs-store-checkout-voucher',
			'label' => __( 'Voucher code', 'bs-store' ),
			'error' => $bs_store_code,
			'attrs' => array( 'maxlength' => '254' ),
		)
	);
	?>
	<button type="submit" class="bs-store-button bs-store-button--secondary"><?php esc_html_e( 'Apply', 'bs-store' ); ?></button>
</form>
<?php if ( array() !== $args['offers'] ) : ?>
	<div class="bs-store-offers">
		<p><?php esc_html_e( 'Vouchers you can use:', 'bs-store' ); ?></p>
		<ul>
			<?php foreach ( $args['offers'] as $bs_store_offer ) : ?>
				<li><strong><?php echo esc_html( $bs_store_offer['code'] ); ?></strong> — <?php echo esc_html( $bs_store_offer['name'] ); ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endif; ?>

<?php if ( ! $args['one_page'] && ! empty( $args['done']['summary'] ) ) : ?>
	<p class="bs-store-checkout__next"><a class="bs-store-button" href="<?php echo esc_url( bs_store_links()->checkout_step( 'login' ) ); ?>"><?php esc_html_e( 'Continue', 'bs-store' ); ?></a></p>
<?php endif; ?>
