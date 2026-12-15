<?php
/**
 * The page of one cart, with "create an order from this cart" while it is not ordered.
 *
 * Expects $bs_store: cart, customer (or null), order (or null), notice, errors, lines (CartService::lines() shape),
 * totals (OrderService::totals_for() or null), carriers, addresses (id => text), states (id => name), delivery, invoice (address lines).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartsPage;
use BlazingSun\Store\Admin\Pages\CustomerViewPage;
use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Service\OrderPresenter;

defined( 'ABSPATH' ) || exit;

$bs_store_cart     = $bs_store['cart'];
$bs_store_customer = $bs_store['customer'];
$bs_store_totals   = $bs_store['totals'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1>
			<?php
			/* translators: %d: cart number. */
			echo esc_html( sprintf( __( 'Cart #%d', 'bs-store' ), $bs_store_cart->id() ) );
			?>
		</h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( CartsPage::url() ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] && array() === $bs_store['errors'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php foreach ( $bs_store['errors'] as $bs_store_error ) : ?>
		<div class="bs-admin-notice bs-admin-notice--error" role="alert"><?php echo esc_html( $bs_store_error ); ?></div>
	<?php endforeach; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Customer', 'bs-store' ); ?></h2>
		<?php if ( null === $bs_store_customer ) : ?>
			<p><?php esc_html_e( 'A visitor who was not logged in.', 'bs-store' ); ?></p>
		<?php else : ?>
			<p>
				<a href="<?php echo esc_url( CustomerViewPage::url( $bs_store_customer->id() ) ); ?>"><?php echo esc_html( trim( $bs_store_customer->get( 'firstname' ) . ' ' . $bs_store_customer->get( 'lastname' ) ) ); ?></a>
				(<?php echo esc_html( (string) $bs_store_customer->get( 'email' ) ); ?>)
			</p>
		<?php endif; ?>
		<p><strong><?php esc_html_e( 'Delivery address', 'bs-store' ); ?>:</strong> <?php echo esc_html( array() === $bs_store['delivery'] ? '—' : implode( ', ', $bs_store['delivery'] ) ); ?></p>
		<p><strong><?php esc_html_e( 'Invoice address', 'bs-store' ); ?>:</strong> <?php echo esc_html( array() === $bs_store['invoice'] ? '—' : implode( ', ', $bs_store['invoice'] ) ); ?></p>
		<?php if ( null !== $bs_store['order'] ) : ?>
			<p><a class="button" href="<?php echo esc_url( OrderAdmin::order_url( $bs_store['order']->id() ) ); ?>">
				<?php
				/* translators: %s: order reference. */
				echo esc_html( sprintf( __( 'This cart is order %s', 'bs-store' ), (string) $bs_store['order']->get( 'reference' ) ) );
				?>
			</a></p>
		<?php endif; ?>
	</div>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Products', 'bs-store' ); ?></h2>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Unit price', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
			</tr></thead>
			<tbody>
				<?php if ( array() === $bs_store['lines'] ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'The cart is empty.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
					<tr>
						<td><?php echo esc_html( $bs_store_line['name'] . ( '' === $bs_store_line['attributes'] ? '' : ' - ' . $bs_store_line['attributes'] ) ); ?></td>
						<td><?php echo esc_html( '' === $bs_store_line['unit_price_formatted'] ? '—' : $bs_store_line['unit_price_formatted'] ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_line['quantity'] ); ?></td>
						<td><?php echo esc_html( '' === $bs_store_line['total_formatted'] ? '—' : $bs_store_line['total_formatted'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( null !== $bs_store_totals ) : ?>
			<?php $bs_store_currency = (int) $bs_store_totals['id_currency']; ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><?php esc_html_e( 'Products', 'bs-store' ); ?></th><td><?php echo esc_html( OrderPresenter::money( (float) $bs_store_totals['products_incl'], $bs_store_currency ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Discounts', 'bs-store' ); ?></th><td><?php echo esc_html( OrderPresenter::money( (float) $bs_store_totals['discounts_incl'], $bs_store_currency ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Shipping', 'bs-store' ); ?></th><td><?php echo esc_html( OrderPresenter::money( (float) $bs_store_totals['shipping_incl'], $bs_store_currency ) ); ?></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Total', 'bs-store' ); ?></th><td><strong><?php echo esc_html( OrderPresenter::money( (float) $bs_store_totals['paid_incl'], $bs_store_currency ) ); ?></strong></td></tr>
			</table>
		<?php endif; ?>
	</div>

	<?php if ( null === $bs_store['order'] && null !== $bs_store_customer && array() !== $bs_store['lines'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Create an order from this cart', 'bs-store' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_cart_order">
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_cart->id() ); ?>">
				<?php wp_nonce_field( CartsPage::SLUG . '-' . $bs_store_cart->id() ); ?>
				<table class="form-table" role="presentation">
					<?php
					foreach ( array(
						'id_address_delivery' => __( 'Delivery address', 'bs-store' ),
						'id_address_invoice'  => __( 'Invoice address', 'bs-store' ),
					) as $bs_store_field => $bs_store_label ) :
						?>
						<tr>
							<th scope="row"><label for="bs-store-cart-<?php echo esc_attr( $bs_store_field ); ?>"><?php echo esc_html( $bs_store_label ); ?></label></th>
							<td>
								<select id="bs-store-cart-<?php echo esc_attr( $bs_store_field ); ?>" name="<?php echo esc_attr( $bs_store_field ); ?>">
									<?php foreach ( $bs_store['addresses'] as $bs_store_id => $bs_store_text ) : ?>
										<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php selected( $bs_store_id, (int) $bs_store_cart->get( $bs_store_field ) ); ?>><?php echo esc_html( $bs_store_text ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="bs-store-cart-carrier"><?php esc_html_e( 'Carrier', 'bs-store' ); ?></label></th>
						<td>
							<select id="bs-store-cart-carrier" name="id_carrier" aria-describedby="bs-store-cart-carrier-help">
								<?php if ( array() === $bs_store['carriers'] ) : ?>
									<option value="0"><?php esc_html_e( 'Nothing to ship', 'bs-store' ); ?></option>
								<?php endif; ?>
								<?php foreach ( $bs_store['carriers'] as $bs_store_carrier ) : ?>
									<option value="<?php echo esc_attr( (string) $bs_store_carrier['id_carrier'] ); ?>" <?php selected( $bs_store_carrier['id_carrier'], (int) $bs_store_cart->get( 'id_carrier' ) ); ?>><?php echo esc_html( $bs_store_carrier['name'] . ' (' . $bs_store_carrier['price_formatted'] . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="bs-store-cart-carrier-help"><?php esc_html_e( 'Carriers that deliver to the cart\'s current delivery address. If you pick another address, the carrier must also deliver there.', 'bs-store' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-cart-payment"><?php esc_html_e( 'Payment method', 'bs-store' ); ?></label></th>
						<td><input type="text" class="regular-text" id="bs-store-cart-payment" name="payment" value="<?php esc_attr_e( 'Back office', 'bs-store' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-cart-state"><?php esc_html_e( 'Order status', 'bs-store' ); ?></label></th>
						<td>
							<select id="bs-store-cart-state" name="id_order_state" aria-describedby="bs-store-cart-state-help">
								<?php foreach ( $bs_store['states'] as $bs_store_id => $bs_store_name ) : ?>
									<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>"><?php echo esc_html( $bs_store_name ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="bs-store-cart-state-help"><?php esc_html_e( 'A status that counts the order as validated records a payment of the full total.', 'bs-store' ); ?></p>
						</td>
					</tr>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Create the order', 'bs-store' ); ?></button></p>
			</form>
		</div>
	<?php endif; ?>
</div>
