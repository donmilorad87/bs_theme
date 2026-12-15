<?php
/**
 * Order page, right column: customer, shipping, documents and addresses. Included by order.php (same variables).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Controller\PdfController;
use BlazingSun\Store\Service\OrderMath;

defined( 'ABSPATH' ) || exit;

$bs_store_customer = $bs_store['customer']['customer'];
$bs_store_carrier  = $bs_store['carrier']['row'];
?>
<section class="bs-admin-section" aria-labelledby="bs-store-order-customer">
	<h2 id="bs-store-order-customer"><?php esc_html_e( 'Customer', 'bs-store' ); ?></h2>
	<?php if ( null === $bs_store_customer ) : ?>
		<p><?php esc_html_e( 'The customer no longer exists.', 'bs-store' ); ?></p>
	<?php else : ?>
		<p>
			<a href="<?php echo esc_url( OrderAdmin::url( 'bs-store-customer-view', array( 'id' => $bs_store_customer->id() ) ) ); ?>"><strong><?php echo esc_html( trim( $bs_store_customer->get( 'firstname' ) . ' ' . $bs_store_customer->get( 'lastname' ) ) ); ?></strong></a><br>
			<a href="mailto:<?php echo esc_attr( (string) $bs_store_customer->get( 'email' ) ); ?>"><?php echo esc_html( (string) $bs_store_customer->get( 'email' ) ); ?></a><br>
			<?php
			/* translators: 1: number of valid orders, 2: amount spent. */
			echo esc_html( sprintf( __( 'Valid orders: %1$d. Total spent: %2$s.', 'bs-store' ), $bs_store['customer']['orders'], $bs_store_money( $bs_store['customer']['spent'] ) ) );
			?>
		</p>
	<?php endif; ?>
</section>

<section class="bs-admin-section" aria-labelledby="bs-store-order-shipping">
	<h2 id="bs-store-order-shipping"><?php esc_html_e( 'Shipping', 'bs-store' ); ?></h2>
	<?php if ( null === $bs_store_carrier ) : ?>
		<p><?php esc_html_e( 'Nothing to ship: the order has no carrier.', 'bs-store' ); ?></p>
	<?php else : ?>
		<p>
			<?php
			/* translators: 1: carrier name, 2: weight, 3: shipping cost. */
			echo esc_html( sprintf( __( 'Carrier: %1$s. Weight: %2$s. Shipping cost: %3$s.', 'bs-store' ), $bs_store['carrier']['name'], (string) round( (float) $bs_store_carrier->get( 'weight' ), 3 ), $bs_store_money( (float) $bs_store_carrier->get( 'shipping_cost_tax_incl' ) ) ) );
			?>
			<?php if ( '' !== $bs_store['view']['tracking_url'] ) : ?>
				<a href="<?php echo esc_url( $bs_store['view']['tracking_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Track the parcel', 'bs-store' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
		$bs_store_cart_row = \BlazingSun\Store\Model\Cart::find( (int) $bs_store['order']->get( 'id_cart' ) );
		$bs_store_choices  = array_filter(
			array(
				1 === (int) $bs_store['order']->get( 'gift' ) ? trim( __( 'Gift-wrapped', 'bs-store' ) . ' ' . (string) $bs_store['order']->get( 'gift_message' ) ) : '',
				1 === (int) $bs_store['order']->get( 'recyclable' ) ? __( 'Recycled packaging', 'bs-store' ) : '',
				null !== $bs_store_cart_row && 1 === (int) $bs_store_cart_row->get( 'allow_seperated_package' ) ? __( 'Send the products in stock at once and the rest when it arrives', 'bs-store' ) : '',
			)
		);
		?>
		<?php if ( array() !== $bs_store_choices ) : ?>
			<ul>
				<?php foreach ( $bs_store_choices as $bs_store_choice ) : ?>
					<li><?php echo esc_html( $bs_store_choice ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>" class="bs-store-fieldgrid">
			<?php $bs_store_form( 'bs_store_order_tracking' ); ?>
			<p><label for="bs-store-order-tracking"><?php esc_html_e( 'Tracking number', 'bs-store' ); ?></label>
			<input type="text" id="bs-store-order-tracking" name="tracking_number" maxlength="64" value="<?php echo esc_attr( $bs_store['view']['tracking_number'] ); ?>" required></p>
			<p class="bs-store-fieldgrid__actions"><label><input type="checkbox" name="notify" value="1" checked> <?php esc_html_e( 'Email it to the customer', 'bs-store' ); ?></label>
			<button type="submit" class="button"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
		</form>
	<?php endif; ?>
</section>

<section class="bs-admin-section" aria-labelledby="bs-store-order-documents">
	<h2 id="bs-store-order-documents"><?php esc_html_e( 'Documents', 'bs-store' ); ?></h2>
	<ul>
		<?php foreach ( $bs_store['invoices'] as $bs_store_invoice ) : ?>
			<li>
				<a href="<?php echo esc_url( PdfController::url( 'invoice', $bs_store_id ) ); ?>"><?php echo esc_html( __( 'Invoice', 'bs-store' ) . ' ' . OrderMath::document_number( $bs_store['prefixes']['invoice'], (int) $bs_store_invoice->get( 'number' ) ) ); ?></a>
				· <?php echo esc_html( (string) $bs_store_invoice->get( 'date_add' ) ); ?>
				<?php if ( (int) $bs_store_invoice->get( 'delivery_number' ) > 0 ) : ?>
					· <a href="<?php echo esc_url( PdfController::url( 'delivery_slip', $bs_store_id ) ); ?>"><?php echo esc_html( __( 'Delivery slip', 'bs-store' ) . ' ' . OrderMath::document_number( $bs_store['prefixes']['delivery'], (int) $bs_store_invoice->get( 'delivery_number' ) ) ); ?></a>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
		<?php foreach ( $bs_store['slips'] as $bs_store_slip ) : ?>
			<li>
				<a href="<?php echo esc_url( PdfController::url( 'order_slip', $bs_store_id, $bs_store_slip->id() ) ); ?>"><?php echo esc_html( __( 'Credit slip', 'bs-store' ) . ' ' . OrderMath::document_number( $bs_store['prefixes']['slip'], $bs_store_slip->id() ) ); ?></a>
				· <?php echo esc_html( $bs_store_money( (float) $bs_store_slip->get( 'amount' ) + (float) $bs_store_slip->get( 'shipping_cost_amount' ) ) ); ?>
				· <?php echo esc_html( (string) $bs_store_slip->get( 'date_add' ) ); ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( array() === $bs_store['invoices'] && array() === $bs_store['slips'] ) : ?>
		<p><?php esc_html_e( 'No documents yet. The invoice is made when the order reaches a status that allows invoices.', 'bs-store' ); ?></p>
	<?php endif; ?>
	<?php if ( array() === $bs_store['invoices'] && $bs_store['invoicing'] ) : ?>
		<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
			<?php $bs_store_form( 'bs_store_order_invoice' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Generate invoice now', 'bs-store' ); ?></button>
		</form>
	<?php endif; ?>
</section>

<section class="bs-admin-section" aria-labelledby="bs-store-order-addresses">
	<h2 id="bs-store-order-addresses"><?php esc_html_e( 'Addresses', 'bs-store' ); ?></h2>
	<?php
	foreach ( array(
		'delivery' => __( 'Delivery address', 'bs-store' ),
		'invoice'  => __( 'Invoice address', 'bs-store' ),
	) as $bs_store_which => $bs_store_label ) :
		?>
		<h3><?php echo esc_html( $bs_store_label ); ?></h3>
		<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $bs_store['view'][ $bs_store_which . '_address' ] ) ), array( 'br' => array() ) ); ?></address>
		<?php if ( count( $bs_store['addresses'] ) > 1 ) : ?>
			<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
				<?php $bs_store_form( 'bs_store_order_address' ); ?>
				<input type="hidden" name="which" value="<?php echo esc_attr( $bs_store_which ); ?>">
				<label for="bs-store-order-address-<?php echo esc_attr( $bs_store_which ); ?>" class="screen-reader-text"><?php echo esc_html( $bs_store_label ); ?></label>
				<select id="bs-store-order-address-<?php echo esc_attr( $bs_store_which ); ?>" name="id_address">
					<?php foreach ( $bs_store['addresses'] as $bs_store_key => $bs_store_text ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_store_key ); ?>" <?php selected( $bs_store_key, (int) $bs_store_order->get( 'id_address_' . $bs_store_which ) ); ?>><?php echo esc_html( $bs_store_text ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button"><?php esc_html_e( 'Use this address', 'bs-store' ); ?></button>
			</form>
		<?php endif; ?>
	<?php endforeach; ?>
</section>
