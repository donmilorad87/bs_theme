<?php
/**
 * Invoices, Delivery Slips and Credit Slips pages: PDF by date range, invoices by status, the list of credit slips.
 *
 * Expects $bs_store: slug, title, intro, action (bulk PDF handler), states (id => name, count; empty for none),
 * slips (rows, or null for no list), paged, pages, enabled, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Controller\PdfController;

defined( 'ABSPATH' ) || exit;

$bs_store_options = admin_url( 'admin.php?page=bs-store-document-options' );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['title'] ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( $bs_store_options ); ?>"><?php esc_html_e( 'Document options', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<?php if ( ! $bs_store['enabled'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--warning" role="status"><?php esc_html_e( 'Invoices are switched off: new orders get no invoice. Switch them on under Document options.', 'bs-store' ); ?></div>
	<?php endif; ?>
	<p><?php echo esc_html( $bs_store['intro'] ); ?></p>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'By date', 'bs-store' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank">
			<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store['action'] ); ?>">
			<input type="hidden" name="back" value="<?php echo esc_attr( $bs_store['slug'] ); ?>">
			<?php wp_nonce_field( PdfController::BULK_NONCE ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bs-store-pdf-from"><?php esc_html_e( 'From', 'bs-store' ); ?></label></th>
					<td><input type="date" id="bs-store-pdf-from" name="date_from" required value="<?php echo esc_attr( gmdate( 'Y-m-01' ) ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="bs-store-pdf-to"><?php esc_html_e( 'To', 'bs-store' ); ?></label></th>
					<td><input type="date" id="bs-store-pdf-to" name="date_to" required value="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>"></td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Download PDF', 'bs-store' ); ?></button></p>
		</form>
	</div>

	<?php if ( array() !== $bs_store['states'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'By order status', 'bs-store' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank">
				<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store['action'] ); ?>">
				<input type="hidden" name="back" value="<?php echo esc_attr( $bs_store['slug'] ); ?>">
				<?php wp_nonce_field( PdfController::BULK_NONCE ); ?>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Order statuses', 'bs-store' ); ?></legend>
					<?php foreach ( $bs_store['states'] as $bs_store_id => $bs_store_state ) : ?>
						<p><label>
							<input type="checkbox" name="states[]" value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php disabled( 0, $bs_store_state['count'] ); ?>>
							<?php
							/* translators: 1: order status, 2: number of invoices. */
							echo esc_html( sprintf( __( '%1$s (%2$d)', 'bs-store' ), $bs_store_state['name'], $bs_store_state['count'] ) );
							?>
						</label></p>
					<?php endforeach; ?>
				</fieldset>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Download PDF', 'bs-store' ); ?></button></p>
			</form>
		</div>
	<?php endif; ?>

	<?php if ( null !== $bs_store['slips'] ) : ?>
		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Number', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Order', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Customer', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Amount', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'PDF', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['slips'] ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No credit slips yet.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['slips'] as $bs_store_slip ) : ?>
					<tr>
						<td><?php echo esc_html( $bs_store_slip['number'] ); ?></td>
						<td><a href="<?php echo esc_url( $bs_store_slip['order_url'] ); ?>"><?php echo esc_html( $bs_store_slip['reference'] ); ?></a></td>
						<td><?php echo esc_html( $bs_store_slip['customer'] ); ?></td>
						<td><?php echo esc_html( $bs_store_slip['amount'] ); ?></td>
						<td><?php echo esc_html( $bs_store_slip['date'] ); ?></td>
						<td><a href="<?php echo esc_url( $bs_store_slip['pdf'] ); ?>" target="_blank"><?php esc_html_e( 'Download', 'bs-store' ); ?></a></td>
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
