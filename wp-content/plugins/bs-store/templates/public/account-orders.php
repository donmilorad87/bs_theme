<?php
/**
 * "My account" order history.
 *
 * $args: see Service\AccountPages::view() (orders).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() === $args['orders'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You have not placed any orders yet.', 'bs-store' ); ?> <a href="<?php echo esc_url( bs_store_links()->home() ); ?>"><?php esc_html_e( 'Visit the shop', 'bs-store' ); ?></a></p>
<?php else : ?>
	<table class="bs-store-table bs-store-account__table">
		<caption class="screen-reader-text"><?php esc_html_e( 'Your orders', 'bs-store' ); ?></caption>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Payment', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Invoice', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $args['orders'] as $bs_store_order ) : ?>
				<tr>
					<th scope="row"><a href="<?php echo esc_url( $bs_store_order['url'] ); ?>"><?php echo esc_html( $bs_store_order['reference'] ); ?></a></th>
					<td><?php echo esc_html( $bs_store_order['date'] ); ?></td>
					<td><?php echo esc_html( $bs_store_order['total'] ); ?></td>
					<td><?php echo esc_html( $bs_store_order['payment'] ); ?></td>
					<td><?php echo esc_html( $bs_store_order['state'] ); ?></td>
					<td>
						<?php if ( '' !== $bs_store_order['invoice'] ) : ?>
							<?php /* translators: %s: order reference. */ ?>
							<a href="<?php echo esc_url( $bs_store_order['invoice'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Invoice of order %s (PDF)', 'bs-store' ), $bs_store_order['reference'] ) ); ?>"><?php esc_html_e( 'PDF', 'bs-store' ); ?></a>
						<?php else : ?>
							<span aria-label="<?php esc_attr_e( 'No invoice yet', 'bs-store' ); ?>">—</span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
