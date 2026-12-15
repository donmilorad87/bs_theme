<?php
/**
 * Orders of the seller's shop (only the seller's part of each order).
 *
 * Override: copy to blazing-sun/bs-store/marketplace-seller-orders.php in your theme.
 * $args: see marketplace-seller.php, plus rows (SellerOrders::view()).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_states = array(
	'new'       => __( 'To ship', 'bs-store-marketplace' ),
	'shipped'   => __( 'Shipped', 'bs-store-marketplace' ),
	'delivered' => __( 'Delivered', 'bs-store-marketplace' ),
	'cancelled' => __( 'Cancelled', 'bs-store-marketplace' ),
);
?>
<?php if ( array() === $args['rows'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'No orders yet.', 'bs-store-marketplace' ); ?></p>
<?php else : ?>
	<div class="bs-mp-scroll">
		<table class="bs-store-table bs-mp-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Order', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Customer', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'bs-store-marketplace' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Your earning', 'bs-store-marketplace' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $args['rows'] as $bs_store_mp_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'id', $bs_store_mp_row['id_order'], bs_store_links()->page( 'seller/order' ) ) ); ?>"><?php echo esc_html( $bs_store_mp_row['reference'] ); ?></a></td>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $bs_store_mp_row['date'] ) ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_row['buyer'] ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_states[ $bs_store_mp_row['status'] ] ?? $bs_store_mp_row['status'] ); ?></td>
						<td><?php echo esc_html( $bs_store_mp_row['earning'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
<?php endif; ?>
