<?php
/**
 * A read-only stock report: filters, a table of already formatted cells, page links.
 *
 * Expects $bs_store: title, slug, intro, columns (headings), rows (lists of strings), total, pages, paged,
 * warehouse, warehouses (id => name), reason, reasons (id => name, or null for no reason filter), days (int, or null for no period field).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store['title'] ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<p class="description"><?php echo esc_html( $bs_store['intro'] ); ?></p>

	<form method="get" class="bs-admin-section">
		<input type="hidden" name="page" value="<?php echo esc_attr( $bs_store['slug'] ); ?>">
		<label for="bs-store-report-warehouse"><?php esc_html_e( 'Warehouse', 'bs-store' ); ?></label>
		<select id="bs-store-report-warehouse" name="id_warehouse">
			<?php if ( null !== $bs_store['reasons'] ) : ?>
				<option value="0"><?php esc_html_e( 'All warehouses', 'bs-store' ); ?></option>
			<?php endif; ?>
			<?php foreach ( $bs_store['warehouses'] as $bs_store_id => $bs_store_name ) : ?>
				<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php selected( $bs_store['warehouse'], (int) $bs_store_id ); ?>><?php echo esc_html( $bs_store_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php if ( null !== $bs_store['reasons'] ) : ?>
			<label for="bs-store-report-reason"><?php esc_html_e( 'Reason', 'bs-store' ); ?></label>
			<select id="bs-store-report-reason" name="id_reason">
				<option value="0"><?php esc_html_e( 'All reasons', 'bs-store' ); ?></option>
				<?php foreach ( $bs_store['reasons'] as $bs_store_id => $bs_store_name ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php selected( $bs_store['reason'], (int) $bs_store_id ); ?>><?php echo esc_html( $bs_store_name ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<?php if ( null !== $bs_store['days'] ) : ?>
			<label for="bs-store-report-days"><?php esc_html_e( 'Sales of the last (days)', 'bs-store' ); ?></label>
			<input type="number" min="1" step="1" id="bs-store-report-days" name="days" value="<?php echo esc_attr( (string) $bs_store['days'] ); ?>">
		<?php endif; ?>
		<button type="submit" class="button"><?php esc_html_e( 'Show', 'bs-store' ); ?></button>
	</form>

	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<?php foreach ( $bs_store['columns'] as $bs_store_heading ) : ?>
					<th scope="col"><?php echo esc_html( $bs_store_heading ); ?></th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rows'] ) : ?>
				<tr><td colspan="<?php echo esc_attr( (string) count( $bs_store['columns'] ) ); ?>"><?php esc_html_e( 'Nothing here yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
				<tr>
					<?php foreach ( $bs_store_row as $bs_store_cell ) : ?>
						<td><?php echo esc_html( $bs_store_cell ); ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php require __DIR__ . '/stock-pager.php'; ?>
</div>
