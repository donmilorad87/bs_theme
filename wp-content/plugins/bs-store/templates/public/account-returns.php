<?php
/**
 * "My account" merchandise returns.
 *
 * $args: see Service\AccountPages::view() (returns).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( array() === $args['returns'] ) : ?>
	<p class="bs-store-empty"><?php esc_html_e( 'You have not asked to return anything.', 'bs-store' ); ?></p>
<?php else : ?>
	<table class="bs-store-table bs-store-account__table">
		<caption class="screen-reader-text"><?php esc_html_e( 'Your return requests', 'bs-store' ); ?></caption>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Return', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $args['returns'] as $bs_store_row ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( '#' . $bs_store_row['id'] ); ?></th>
					<td>
					<?php
					if ( '' !== $bs_store_row['url'] ) :
						?>
						<a href="<?php echo esc_url( $bs_store_row['url'] ); ?>"><?php echo esc_html( $bs_store_row['reference'] ); ?></a><?php endif; ?></td>
					<td><?php echo esc_html( $bs_store_row['date'] ); ?></td>
					<td><?php echo esc_html( $bs_store_row['state'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
