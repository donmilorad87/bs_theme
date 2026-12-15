<?php
/**
 * Marketplace → Commissions: each seller's part of each order, with its lines.
 *
 * Expects $bs_store_mp_view: rows (SellerOrders::view() + id_seller), total, paged, seller, sellers, statuses,
 * order (callable: order id => admin address), url (callable).
 *
 * @package BlazingSun\StoreMarketplace
 */

defined( 'ABSPATH' ) || exit;

$bs_store_mp_url = $bs_store_mp_view['url'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Commissions', 'bs-store-marketplace' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<form method="get" class="bs-admin-section">
		<input type="hidden" name="page" value="bs-store-mp-earnings">
		<label for="bs-mp-seller-filter"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></label>
		<select id="bs-mp-seller-filter" name="seller">
			<option value="0"><?php esc_html_e( 'All sellers', 'bs-store-marketplace' ); ?></option>
			<?php foreach ( $bs_store_mp_view['sellers'] as $bs_store_mp_id => $bs_store_mp_name ) : ?>
				<option value="<?php echo esc_attr( (string) $bs_store_mp_id ); ?>" <?php selected( $bs_store_mp_view['seller'], $bs_store_mp_id ); ?>><?php echo esc_html( $bs_store_mp_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Show', 'bs-store-marketplace' ); ?></button>
	</form>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Order', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Seller', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Lines (commission per line)', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Shipping share', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Commission', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Refunded', 'bs-store-marketplace' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Owed to the seller', 'bs-store-marketplace' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store_mp_view['rows'] ) : ?>
				<tr><td colspan="8"><?php esc_html_e( 'No sales of sellers yet.', 'bs-store-marketplace' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store_mp_view['rows'] as $bs_store_mp_row ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( ( $bs_store_mp_view['order'] )( $bs_store_mp_row['id_order'] ) ); ?>"><?php echo esc_html( $bs_store_mp_row['reference'] ); ?></a><br><small><?php echo esc_html( $bs_store_mp_row['date'] ); ?></small></td>
					<td><?php echo esc_html( $bs_store_mp_view['sellers'][ $bs_store_mp_row['id_seller'] ] ?? '' ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_view['statuses'][ $bs_store_mp_row['status'] ] ?? $bs_store_mp_row['status'] ); ?></td>
					<td>
						<?php foreach ( $bs_store_mp_row['lines'] as $bs_store_mp_line ) : ?>
							<?php
							/* translators: 1: quantity, 2: product name, 3: line total, 4: commission rate, 5: commission. */
							echo esc_html( sprintf( __( '%1$d × %2$s: %3$s, %4$s %% = %5$s', 'bs-store-marketplace' ), $bs_store_mp_line['quantity'], $bs_store_mp_line['name'], $bs_store_mp_line['total'], wp_strip_all_tags( (string) $bs_store_mp_line['rate'] ), $bs_store_mp_line['commission'] ) );
							?>
							<br>
						<?php endforeach; ?>
					</td>
					<td><?php echo esc_html( $bs_store_mp_row['shipping'] ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_row['commission'] ); ?></td>
					<td><?php echo esc_html( $bs_store_mp_row['refunded'] ); ?></td>
					<td><strong><?php echo esc_html( $bs_store_mp_row['earning'] ); ?></strong></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $bs_store_mp_view['total'] > 30 * $bs_store_mp_view['paged'] ) : ?>
		<p><a class="button" href="
		<?php
		echo esc_url(
			$bs_store_mp_url(
				array_filter(
					array(
						'seller' => $bs_store_mp_view['seller'],
						'paged'  => $bs_store_mp_view['paged'] + 1,
					)
				)
			)
		);
		?>
									"><?php esc_html_e( 'Next page', 'bs-store-marketplace' ); ?></a></p>
	<?php endif; ?>
</div>
