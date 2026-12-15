<?php
/**
 * One order of the seller's shop: the seller's lines, the delivery address, marking it shipped.
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-order.php in your theme.
 * $args: see marketplace-seller.php, plus order (SellerOrders::view()), may_sell.
 *
 * @package BlazingSun\StoreMarketplace
 */

use BlazingSun\StoreMarketplace\Controller\SellerFormsController;

defined( 'ABSPATH' ) || exit;

$bs_store_mp_order  = $args['order'];
$bs_store_mp_states = array(
	'new'       => __( 'To ship', 'bs-store-marketplace' ),
	'shipped'   => __( 'Shipped', 'bs-store-marketplace' ),
	'delivered' => __( 'Delivered', 'bs-store-marketplace' ),
	'cancelled' => __( 'Cancelled', 'bs-store-marketplace' ),
);
?>
<p><a href="<?php echo esc_url( bs_store_links()->page( 'seller/orders' ) ); ?>"><?php esc_html_e( 'Back to the orders', 'bs-store-marketplace' ); ?></a></p>
<h2>
	<?php
	/* translators: 1: order reference, 2: status. */
	echo esc_html( sprintf( __( 'Order %1$s: %2$s', 'bs-store-marketplace' ), $bs_store_mp_order['reference'], $bs_store_mp_states[ $bs_store_mp_order['status'] ] ?? $bs_store_mp_order['status'] ) );
	?>
</h2>
<div class="bs-mp-scroll">
	<table class="bs-store-table bs-mp-table">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Commission', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Your earning', 'bs-store-marketplace' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $bs_store_mp_order['lines'] as $bs_store_mp_line ) : ?>
				<tr>
					<td><?php echo esc_html( $bs_store_mp_line['name'] ); ?></td>
					<td><?php echo esc_html( (string) $bs_store_mp_line['quantity'] ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_line['total'] ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_line['commission'] ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_line['earning'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
<dl class="bs-mp-facts">
	<dt><?php esc_html_e( 'Your share of shipping', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_order['shipping'] ); ?></dd>
	<dt><?php esc_html_e( 'Refunded', 'bs-store-marketplace' ); ?></dt><dd><?php echo esc_html( $bs_store_mp_order['refunded'] ); ?></dd>
	<dt><?php esc_html_e( 'Your earning for this order', 'bs-store-marketplace' ); ?></dt><dd><strong><?php echo esc_html( $bs_store_mp_order['earning'] ); ?></strong></dd>
</dl>
<section class="bs-mp-address" aria-labelledby="bs-mp-ship-to">
	<h3 id="bs-mp-ship-to"><?php esc_html_e( 'Send to', 'bs-store-marketplace' ); ?></h3>
	<address>
		<?php foreach ( $bs_store_mp_order['address'] as $bs_store_mp_address_line ) : ?>
			<?php echo esc_html( $bs_store_mp_address_line ); ?><br>
		<?php endforeach; ?>
	</address>
</section>
<?php if ( 'new' === $bs_store_mp_order['status'] && $args['may_sell'] ) : ?>
	<form method="post" class="bs-store-form bs-mp-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_store_mp_ship">
		<input type="hidden" name="id_order" value="<?php echo esc_attr( (string) $bs_store_mp_order['id_order'] ); ?>">
		<?php wp_nonce_field( SellerFormsController::NONCE ); ?>
		<?php
		bs_store_template_part(
			'field',
			array(
				'name'  => 'tracking',
				'id'    => 'bs-mp-tracking',
				'label' => __( 'Tracking number', 'bs-store-marketplace' ),
				'help'  => __( 'Optional. The customer gets it by email.', 'bs-store-marketplace' ),
				'error' => (string) ( $args['form']['errors']['tracking'] ?? '' ),
			)
		);
		?>
		<p class="bs-store-account__actions"><button type="submit" class="bs-store-button"><?php esc_html_e( 'Mark as shipped', 'bs-store-marketplace' ); ?></button></p>
	</form>
<?php elseif ( '' !== $bs_store_mp_order['tracking'] ) : ?>
	<?php /* translators: %s: tracking number. */ ?>
	<p><?php echo esc_html( sprintf( __( 'Tracking number: %s', 'bs-store-marketplace' ), $bs_store_mp_order['tracking'] ) ); ?></p>
<?php endif; ?>
