<?php
/**
 * Shopping Carts list.
 *
 * Expects $bs_store: rows (display values), ordered (yes | no | ''), paged, pages.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CartsPage;

defined( 'ABSPATH' ) || exit;

$bs_store_filters = array(
	''    => __( 'All', 'bs-store' ),
	'yes' => __( 'Ordered', 'bs-store' ),
	'no'  => __( 'Not ordered', 'bs-store' ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Shopping Carts', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button button-primary" href="<?php echo esc_url( CartsPage::url( array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add new order', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<ul class="subsubsub">
		<?php foreach ( $bs_store_filters as $bs_store_key => $bs_store_label ) : ?>
			<li><?php echo '' === $bs_store_key ? '' : '| '; ?><a href="<?php echo esc_url( CartsPage::url( '' === $bs_store_key ? array() : array( 'ordered' => $bs_store_key ) ) ); ?>" <?php echo $bs_store_key === $bs_store['ordered'] ? 'class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_label ); ?></a></li>
		<?php endforeach; ?>
	</ul>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Cart', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Customer', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Carrier', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Last change', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rows'] ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No carts.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
				<tr>
					<td><a href="<?php echo esc_url( $bs_store_row['url'] ); ?>">#<?php echo esc_html( (string) $bs_store_row['id'] ); ?></a></td>
					<td>
						<?php if ( '' !== $bs_store_row['customer_url'] ) : ?>
							<a href="<?php echo esc_url( $bs_store_row['customer_url'] ); ?>"><?php echo esc_html( $bs_store_row['customer'] ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $bs_store_row['customer'] ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( '' === $bs_store_row['total'] ? '—' : $bs_store_row['total'] ); ?></td>
					<td><?php echo esc_html( '' === $bs_store_row['carrier'] ? '—' : $bs_store_row['carrier'] ); ?></td>
					<td><?php echo esc_html( $bs_store_row['date'] ); ?></td>
					<td>
						<?php if ( '' !== $bs_store_row['order_url'] ) : ?>
							<a href="<?php echo esc_url( $bs_store_row['order_url'] ); ?>"><?php esc_html_e( 'View order', 'bs-store' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Not ordered', 'bs-store' ); ?>
						<?php endif; ?>
					</td>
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
</div>
