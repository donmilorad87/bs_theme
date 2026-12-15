<?php
/**
 * Order list: filters, sortable columns, bulk status change, paging.
 *
 * Expects $bs_store: notice, filters, orderby, order, paged, pages, total, rows, states, kpis.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Admin\Pages\OrdersPage;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\EmptyState;
use BlazingSun\Store\Admin\Ui\Kpi;
use BlazingSun\Store\Admin\Ui\Toolbar;
use BlazingSun\Store\Service\OrderPresenter;

defined( 'ABSPATH' ) || exit;

$bs_store_list    = OrderAdmin::url( OrdersPage::SLUG );
$bs_store_columns = array(
	'id'        => __( 'ID', 'bs-store' ),
	'reference' => __( 'Reference', 'bs-store' ),
	'customer'  => __( 'Customer', 'bs-store' ),
	'total'     => __( 'Total', 'bs-store' ),
	'payment'   => __( 'Payment', 'bs-store' ),
	'state'     => __( 'Status', 'bs-store' ),
	'date'      => __( 'Date', 'bs-store' ),
);
$bs_store_args    = array_filter( $bs_store['filters'] );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Orders', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Add new order', 'bs-store' ), OrderAdmin::url( 'bs-store-carts', array( 'action' => 'new' ) ), 'plus-alt2', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php echo Kpi::row( $bs_store['kpis'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Kpi. ?>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="bs-admin-section">
		<input type="hidden" name="page" value="<?php echo esc_attr( OrdersPage::SLUG ); ?>">
		<h2><?php esc_html_e( 'Find orders', 'bs-store' ); ?></h2>
		<div class="bs-store-fieldgrid">
			<p><label for="bs-store-orders-reference"><?php esc_html_e( 'Reference', 'bs-store' ); ?></label>
			<input type="search" id="bs-store-orders-reference" name="reference" value="<?php echo esc_attr( (string) $bs_store['filters']['reference'] ); ?>"></p>
			<p><label for="bs-store-orders-customer"><?php esc_html_e( 'Customer name or email', 'bs-store' ); ?></label>
			<input type="search" id="bs-store-orders-customer" name="customer" value="<?php echo esc_attr( (string) $bs_store['filters']['customer'] ); ?>"></p>
			<p><label for="bs-store-orders-state"><?php esc_html_e( 'Status', 'bs-store' ); ?></label>
			<select id="bs-store-orders-state" name="state">
				<option value="0"><?php esc_html_e( 'Any', 'bs-store' ); ?></option>
				<?php foreach ( $bs_store['states'] as $bs_store_id => $bs_store_state ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php selected( $bs_store_id, (int) $bs_store['filters']['state'] ); ?>><?php echo esc_html( $bs_store_state['name'] ); ?></option>
				<?php endforeach; ?>
			</select></p>
			<p><label for="bs-store-orders-from"><?php esc_html_e( 'From', 'bs-store' ); ?></label>
			<input type="date" id="bs-store-orders-from" name="from" value="<?php echo esc_attr( (string) $bs_store['filters']['from'] ); ?>"></p>
			<p><label for="bs-store-orders-to"><?php esc_html_e( 'To', 'bs-store' ); ?></label>
			<input type="date" id="bs-store-orders-to" name="to" value="<?php echo esc_attr( (string) $bs_store['filters']['to'] ); ?>"></p>
			<p class="bs-store-fieldgrid__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Search', 'bs-store' ); ?></button>
				<?php if ( array() !== $bs_store_args ) : ?>
					<a class="button" href="<?php echo esc_url( $bs_store_list ); ?>"><?php esc_html_e( 'Reset', 'bs-store' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-admin-section">
		<h2 class="bs-store-list__title"><?php esc_html_e( 'Orders', 'bs-store' ); ?> <?php echo Badge::count( (int) $bs_store['total'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></h2>
		<input type="hidden" name="action" value="bs_store_orders_bulk">
		<?php wp_nonce_field( 'bs-store-orders-bulk' ); ?>
		<div class="tablenav top">
			<div class="alignleft actions">
				<label for="bs-store-orders-bulk-state" class="screen-reader-text"><?php esc_html_e( 'New status for the ticked orders', 'bs-store' ); ?></label>
				<select id="bs-store-orders-bulk-state" name="id_order_state">
					<option value="0"><?php esc_html_e( 'Change status to…', 'bs-store' ); ?></option>
					<?php foreach ( $bs_store['states'] as $bs_store_id => $bs_store_state ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>"><?php echo esc_html( $bs_store_state['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button" data-bs-store-confirm="<?php esc_attr_e( 'Change the status of the ticked orders?', 'bs-store' ); ?>"><?php esc_html_e( 'Apply', 'bs-store' ); ?></button>
			</div>
			<div class="tablenav-pages">
				<?php
				/* translators: %d: number of orders. */
				echo esc_html( sprintf( _n( '%d order', '%d orders', $bs_store['total'], 'bs-store' ), $bs_store['total'] ) );
				?>
			</div>
		</div>
		<div class="bs-store-scroll">
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column"><label class="screen-reader-text" for="bs-store-orders-all"><?php esc_html_e( 'Select all', 'bs-store' ); ?></label><input type="checkbox" id="bs-store-orders-all"></td>
					<?php foreach ( $bs_store_columns as $bs_store_key => $bs_store_label ) : ?>
						<?php
						$bs_store_sorted = $bs_store_key === $bs_store['orderby'];
						$bs_store_next   = $bs_store_sorted && 'asc' === $bs_store['order'] ? 'desc' : 'asc';
						?>
						<th scope="col" class="manage-column <?php echo $bs_store_sorted ? 'sorted ' . esc_attr( $bs_store['order'] ) : 'sortable asc'; ?>" <?php echo $bs_store_sorted ? 'aria-sort="' . ( 'asc' === $bs_store['order'] ? 'ascending' : 'descending' ) . '"' : ''; ?>>
							<a href="
							<?php
							echo esc_url(
								add_query_arg(
									$bs_store_args + array(
										'orderby' => $bs_store_key,
										'order'   => $bs_store_next,
									),
									$bs_store_list
								)
							);
							?>
										"><span><?php echo esc_html( $bs_store_label ); ?></span><span class="sorting-indicators"><span class="sorting-indicator asc" aria-hidden="true"></span><span class="sorting-indicator desc" aria-hidden="true"></span></span></a>
						</th>
					<?php endforeach; ?>
					<th scope="col"><?php esc_html_e( 'New customer', 'bs-store' ); ?></th>
					<th scope="col" class="column-bs_actions"><?php esc_html_e( 'Actions', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['rows'] ) : ?>
					<tr><td colspan="10"><?php echo EmptyState::html( __( 'No orders found.', 'bs-store' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in EmptyState. ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
					<?php $bs_store_link = OrderAdmin::order_url( (int) $bs_store_row['id_order'] ); ?>
					<tr>
						<th scope="row" class="check-column"><label class="screen-reader-text" for="bs-store-order-<?php echo esc_attr( (string) $bs_store_row['id_order'] ); ?>"><?php echo esc_html( (string) $bs_store_row['reference'] ); ?></label><input type="checkbox" id="bs-store-order-<?php echo esc_attr( (string) $bs_store_row['id_order'] ); ?>" name="ids[]" value="<?php echo esc_attr( (string) $bs_store_row['id_order'] ); ?>"></th>
						<td><a href="<?php echo esc_url( $bs_store_link ); ?>"><?php echo esc_html( (string) $bs_store_row['id_order'] ); ?></a></td>
						<td><a href="<?php echo esc_url( $bs_store_link ); ?>"><strong><?php echo esc_html( (string) $bs_store_row['reference'] ); ?></strong></a></td>
						<td><?php echo esc_html( trim( (string) $bs_store_row['customer_name'] ) ); ?><br><small><?php echo esc_html( (string) $bs_store_row['email'] ); ?></small></td>
						<td><?php echo esc_html( OrderPresenter::money( (float) $bs_store_row['total_paid_tax_incl'], (int) $bs_store_row['id_currency'] ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_row['payment'] ); ?></td>
						<td><?php echo Badge::status( (string) $bs_store_row['state_name'], (string) $bs_store_row['state_color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge. ?></td>
						<td><?php echo esc_html( mysql2date( (string) get_option( 'date_format', 'Y-m-d' ) . ' H:i', (string) $bs_store_row['date_add'] ) ); ?></td>
						<td><?php echo 1 === (int) $bs_store_row['new_customer'] ? esc_html__( 'Yes', 'bs-store' ) : esc_html__( 'No', 'bs-store' ); ?></td>
						<td class="column-bs_actions"><?php echo Toolbar::button( __( 'View', 'bs-store' ), $bs_store_link, 'visibility' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
	</form>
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
</div>
