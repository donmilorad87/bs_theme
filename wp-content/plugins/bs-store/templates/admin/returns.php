<?php
/**
 * Merchandise returns: list of requests, or one request with its products, reason and status form.
 *
 * Expects $bs_store: notice, states, return (null for the list), enabled;
 * for a request: order, customer, lines; for the list: rows, pages, paged, state, orders.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\OrderAdmin;
use BlazingSun\Store\Admin\Pages\ReturnsPage;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Controller\PdfController;

defined( 'ABSPATH' ) || exit;

$bs_store_return = $bs_store['return'];
$bs_store_list   = OrderAdmin::url( ReturnsPage::SLUG );
$bs_store_dot    = static function ( int $state ) use ( $bs_store ): void {
	$found = $bs_store['states'][ $state ] ?? array(
		'name'  => '—',
		'color' => '',
	);
	echo Badge::status( $found['name'], $found['color'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge.
};
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1>
			<?php
			if ( null === $bs_store_return ) {
				esc_html_e( 'Merchandise Returns', 'bs-store' );
			} else {
				/* translators: %d: number of the return. */
				echo esc_html( sprintf( __( 'Return #%d', 'bs-store' ), $bs_store_return->id() ) );
			}
			?>
		</h1>
		<div class="bs-admin-header__actions">
			<?php if ( null !== $bs_store_return ) : ?>
				<a class="button" href="<?php echo esc_url( PdfController::url( 'order_return', (int) $bs_store_return->get( 'id_order' ), $bs_store_return->id() ) ); ?>"><?php esc_html_e( 'Return form PDF', 'bs-store' ); ?></a>
				<a class="button" href="<?php echo esc_url( $bs_store_list ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
			<?php else : ?>
				<a class="button" href="<?php echo esc_url( OrderAdmin::url( 'bs-store-document-options' ) ); ?>"><?php esc_html_e( 'Return options', 'bs-store' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php if ( ! $bs_store['enabled'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--warning" role="status"><?php esc_html_e( 'Customers cannot ask for returns at the moment: switch it on under Document Options.', 'bs-store' ); ?></div>
	<?php endif; ?>

	<?php if ( null === $bs_store_return ) : ?>
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( $bs_store_list ); ?>" <?php echo 0 === $bs_store['state'] ? 'class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'All', 'bs-store' ); ?></a></li>
			<?php foreach ( $bs_store['states'] as $bs_store_key => $bs_store_state ) : ?>
				<li>| <a href="<?php echo esc_url( add_query_arg( 'state', $bs_store_key, $bs_store_list ) ); ?>" <?php echo $bs_store_key === $bs_store['state'] ? 'class="current" aria-current="page"' : ''; ?>><?php echo esc_html( $bs_store_state['name'] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Number', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Requested', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['rows'] ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No return requests.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'id', $bs_store_row->id(), $bs_store_list ) ); ?>">#<?php echo esc_html( (string) $bs_store_row->id() ); ?></a></td>
						<td><a href="<?php echo esc_url( OrderAdmin::order_url( (int) $bs_store_row->get( 'id_order' ) ) ); ?>"><?php echo esc_html( $bs_store['orders'][ (int) $bs_store_row->get( 'id_order' ) ] ?? '' ); ?></a></td>
						<td><?php $bs_store_dot( (int) $bs_store_row->get( 'state' ) ); ?></td>
						<td><?php echo esc_html( (string) $bs_store_row->get( 'date_add' ) ); ?></td>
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
	<?php else : ?>
		<section class="bs-admin-section" aria-labelledby="bs-store-return-details">
			<h2 id="bs-store-return-details"><?php esc_html_e( 'Details', 'bs-store' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
					<td>
						<?php if ( null !== $bs_store['order'] ) : ?>
							<a href="<?php echo esc_url( OrderAdmin::order_url( $bs_store['order']->id() ) ); ?>"><?php echo esc_html( (string) $bs_store['order']->get( 'reference' ) ); ?></a>
							<p class="description"><?php esc_html_e( 'Pay the money back from the order page (Refund or return products).', 'bs-store' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Customer', 'bs-store' ); ?></th>
					<td>
						<?php if ( null !== $bs_store['customer'] ) : ?>
							<a href="<?php echo esc_url( OrderAdmin::url( 'bs-store-customer-view', array( 'id' => $bs_store['customer']->id() ) ) ); ?>"><?php echo esc_html( trim( $bs_store['customer']->get( 'firstname' ) . ' ' . $bs_store['customer']->get( 'lastname' ) ) ); ?></a>
							· <?php echo esc_html( (string) $bs_store['customer']->get( 'email' ) ); ?>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Reason', 'bs-store' ); ?></th>
					<td><?php echo wp_kses_post( wpautop( esc_html( (string) $bs_store_return->get( 'question' ) ) ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'bs-store' ); ?></th>
					<td>
						<?php $bs_store_dot( (int) $bs_store_return->get( 'state' ) ); ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="bs_store_return_state">
							<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_return->id() ); ?>">
							<?php wp_nonce_field( ReturnsPage::SLUG . '-' . $bs_store_return->id() ); ?>
							<label for="bs-store-return-state" class="screen-reader-text"><?php esc_html_e( 'New status', 'bs-store' ); ?></label>
							<select id="bs-store-return-state" name="state" aria-describedby="bs-store-return-state-help">
								<?php foreach ( $bs_store['states'] as $bs_store_key => $bs_store_state ) : ?>
									<option value="<?php echo esc_attr( (string) $bs_store_key ); ?>" <?php selected( $bs_store_key, (int) $bs_store_return->get( 'state' ) ); ?>><?php echo esc_html( $bs_store_state['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Change status', 'bs-store' ); ?></button>
							<p class="description" id="bs-store-return-state-help"><?php esc_html_e( 'The customer gets an email with the new status.', 'bs-store' ); ?></p>
						</form>
					</td>
				</tr>
			</table>
		</section>
		<section class="bs-admin-section" aria-labelledby="bs-store-return-products">
			<h2 id="bs-store-return-products"><?php esc_html_e( 'Products sent back', 'bs-store' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Reference', 'bs-store' ); ?></th><th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $bs_store_line['name'] ); ?></td>
							<td><?php echo esc_html( (string) $bs_store_line['reference'] ); ?></td>
							<td><?php echo esc_html( (string) $bs_store_line['quantity'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>
</div>
