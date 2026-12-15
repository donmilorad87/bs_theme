<?php
/**
 * "My account" credit slips (refunds).
 *
 * $args: see Service\AccountPages::view() (slips).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() === $args['slips'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You have no credit slips.', 'bs-store' ); ?></p>
<?php else : ?>
	<table class="bs-store-table bs-store-account__table">
		<caption class="screen-reader-text"><?php esc_html_e( 'Your credit slips', 'bs-store' ); ?></caption>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Credit slip', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Amount', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $args['slips'] as $bs_store_row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( '#' . $bs_store_row['id'] ); ?></th>
					<td>
					<?php
					if ( '' !== $bs_store_row['url'] ) :
						?>
						<a href="<?php echo esc_url( $bs_store_row['url'] ); ?>"><?php echo esc_html( $bs_store_row['reference'] ); ?></a><?php endif; ?></td>
					<td><?php echo esc_html( $bs_store_row['date'] ); ?></td>
					<td><?php echo esc_html( $bs_store_row['amount'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
