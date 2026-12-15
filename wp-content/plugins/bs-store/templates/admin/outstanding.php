<?php
/**
 * Outstanding invoices of business customers.
 *
 * Expects $bs_store: enabled, preferences (address of the setting), rows (display values), pages, paged.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Outstanding', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( ! $bs_store['enabled'] ) : ?>
		<div class="bs-admin-section">
			<p><?php esc_html_e( 'This page lists the unpaid invoices of business customers. It is used when business customers (B2B) are switched on.', 'bs-store' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( $bs_store['preferences'] ); ?>"><?php esc_html_e( 'Customer settings', 'bs-store' ); ?></a></p>
		</div>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Invoices not fully paid yet. "Owed by the customer" adds up all their unpaid invoices in the default currency; it is marked when it is more than the customer may owe.', 'bs-store' ); ?></p>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Invoice', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Customer', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Company', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Invoice total', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Paid', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Owed by the customer', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Allowed', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['rows'] ) : ?>
					<tr><td colspan="8"><?php esc_html_e( 'Every invoice is paid.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( $bs_store_row['order_url'] ); ?>"><?php echo esc_html( $bs_store_row['number'] ); ?></a></td>
						<td><?php echo esc_html( $bs_store_row['date'] ); ?></td>
						<td><a href="<?php echo esc_url( $bs_store_row['customer_url'] ); ?>"><?php echo esc_html( $bs_store_row['customer'] ); ?></a></td>
						<td><?php echo esc_html( $bs_store_row['company'] ); ?></td>
						<td><?php echo esc_html( $bs_store_row['total'] ); ?></td>
						<td><?php echo esc_html( $bs_store_row['paid'] ); ?></td>
						<td>
							<?php echo esc_html( $bs_store_row['owed'] ); ?>
							<?php if ( $bs_store_row['over'] ) : ?>
								<strong class="bs-store-over-limit"><?php esc_html_e( '(over the allowed amount)', 'bs-store' ); ?></strong>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( $bs_store_row['allowed'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $bs_store['pages'] > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'current' => $bs_store['paged'],
							'total'   => $bs_store['pages'],
						)
					)
				);
				?>
			</div></div>
		<?php endif; ?>
	<?php endif; ?>
</div>
