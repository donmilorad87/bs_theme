<?php
/**
 * Stock Management: the list of products that use warehouses, or one product with its stock per warehouse and the change forms.
 *
 * Expects $bs_store: view (list | product), slug; list: rows, total, pages, paged, search;
 * product: info, product, combo, warehouses, reasons_in, reasons_out, default_in, default_out, notice.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_base = add_query_arg( 'page', $bs_store['slug'], admin_url( 'admin.php' ) );
?>
<div class="wrap bs-admin-page">
<?php if ( 'list' === $bs_store['view'] ) : ?>
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Stock Management', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Products that use warehouses (switched on in the product’s Quantities tab). Physical: what is on the shelves. Usable: what can be sold, without goods put aside.', 'bs-store' ); ?></p>
	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( $bs_store['slug'] ); ?>">
		<p class="search-box">
			<label class="screen-reader-text" for="bs-store-stock-search"><?php esc_html_e( 'Search products', 'bs-store' ); ?></label>
			<input type="search" id="bs-store-stock-search" name="s" value="<?php echo esc_attr( $bs_store['search'] ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Search', 'bs-store' ); ?></button>
		</p>
	</form>
	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Combination', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Reference', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Physical', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Usable', 'bs-store' ); ?></th>
				<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'bs-store' ); ?></span></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rows'] ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No product uses warehouses yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
				<tr>
					<td><?php echo esc_html( $bs_store_row['name'] ); ?></td>
					<td><?php echo esc_html( (string) ( $bs_store_row['combination'] ?? '' ) ); ?></td>
					<td><?php echo esc_html( $bs_store_row['reference'] ); ?></td>
					<td><?php echo esc_html( $bs_store_row['physical'] ); ?></td>
					<td><?php echo esc_html( $bs_store_row['usable'] ); ?></td>
					<td>
						<a class="button" href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'action'               => 'manage',
									'id_product'           => (int) $bs_store_row['id_product'],
									'id_product_attribute' => (int) $bs_store_row['id_product_attribute'],
								),
								$bs_store_base
							)
						);
						?>
						"><?php esc_html_e( 'Add, remove or move stock', 'bs-store' ); ?></a>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php require __DIR__ . '/stock-pager.php'; ?>
<?php else : ?>
	<?php
	$bs_store_title             = '' !== (string) $bs_store['info']['combination'] ? $bs_store['info']['name'] . ' — ' . $bs_store['info']['combination'] : $bs_store['info']['name'];
	$bs_store_hidden            = static function () use ( $bs_store ): void {
		echo '<input type="hidden" name="action" value="bs_store_stock_change">';
		echo '<input type="hidden" name="id_product" value="' . esc_attr( (string) $bs_store['product'] ) . '">';
		echo '<input type="hidden" name="id_product_attribute" value="' . esc_attr( (string) $bs_store['combo'] ) . '">';
		wp_nonce_field( 'bs_store_stock_change' );
	};
	$bs_store_select            = static function ( string $name, string $id, array $options, int $selected ): void {
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		foreach ( $options as $bs_store_value => $bs_store_label ) {
			echo '<option value="' . esc_attr( (string) $bs_store_value ) . '"' . selected( $selected, (int) $bs_store_value, false ) . '>' . esc_html( $bs_store_label ) . '</option>';
		}
		echo '</select>';
	};
	$bs_store_warehouse_options = array();
	foreach ( $bs_store['warehouses'] as $bs_store_w ) {
		$bs_store_warehouse_options[ (int) $bs_store_w['id_warehouse'] ] = $bs_store_w['reference'] . ' — ' . $bs_store_w['name'];
	}
	?>
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store_title ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( $bs_store_base ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Stock per warehouse', 'bs-store' ); ?></h2>
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Warehouse', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Valuation method', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Physical', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Usable', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Average purchase price', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['warehouses'] ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Add a warehouse first.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['warehouses'] as $bs_store_w ) : ?>
					<tr>
						<td><?php echo esc_html( $bs_store_w['reference'] . ' — ' . $bs_store_w['name'] ); ?></td>
						<td><?php echo esc_html( $bs_store_w['management_type'] ); ?></td>
						<td><?php echo esc_html( $bs_store_w['physical'] ); ?></td>
						<td><?php echo esc_html( $bs_store_w['usable'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (float) $bs_store_w['price_te'], 2 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<?php if ( array() !== $bs_store_warehouse_options ) : ?>
		<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Add stock', 'bs-store' ); ?></h2>
			<?php $bs_store_hidden(); ?>
			<input type="hidden" name="operation" value="add">
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="bs-store-add-warehouse"><?php esc_html_e( 'Warehouse', 'bs-store' ); ?></label></th><td><?php $bs_store_select( 'id_warehouse', 'bs-store-add-warehouse', $bs_store_warehouse_options, 0 ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-add-quantity"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></label></th><td><input type="number" min="1" step="1" id="bs-store-add-quantity" name="quantity" required></td></tr>
				<tr><th scope="row"><label for="bs-store-add-price"><?php esc_html_e( 'Unit purchase price (tax excl.)', 'bs-store' ); ?></label></th><td><input type="text" inputmode="decimal" id="bs-store-add-price" name="price_te" value="<?php echo esc_attr( (string) (float) $bs_store['info']['wholesale_price'] ); ?>" aria-describedby="bs-store-add-price-help"><p class="description" id="bs-store-add-price-help"><?php esc_html_e( 'In the currency of the warehouse. Used to value the stock.', 'bs-store' ); ?></p></td></tr>
				<tr><th scope="row"><label for="bs-store-add-usable"><?php esc_html_e( 'Can be sold', 'bs-store' ); ?></label></th><td><input type="checkbox" id="bs-store-add-usable" name="usable" value="1" checked></td></tr>
				<tr><th scope="row"><label for="bs-store-add-reason"><?php esc_html_e( 'Reason', 'bs-store' ); ?></label></th><td><?php $bs_store_select( 'reason', 'bs-store-add-reason', $bs_store['reasons_in'], $bs_store['default_in'] ); ?></td></tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Add stock', 'bs-store' ); ?></button></p>
		</form>

		<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Remove stock', 'bs-store' ); ?></h2>
			<?php $bs_store_hidden(); ?>
			<input type="hidden" name="operation" value="remove">
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="bs-store-remove-warehouse"><?php esc_html_e( 'Warehouse', 'bs-store' ); ?></label></th><td><?php $bs_store_select( 'id_warehouse', 'bs-store-remove-warehouse', $bs_store_warehouse_options, 0 ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-remove-quantity"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></label></th><td><input type="number" min="1" step="1" id="bs-store-remove-quantity" name="quantity" required></td></tr>
				<tr><th scope="row"><label for="bs-store-remove-usable"><?php esc_html_e( 'Take from what can be sold', 'bs-store' ); ?></label></th><td><input type="checkbox" id="bs-store-remove-usable" name="usable" value="1" checked aria-describedby="bs-store-remove-usable-help"><p class="description" id="bs-store-remove-usable-help"><?php esc_html_e( 'Untick to take from goods put aside.', 'bs-store' ); ?></p></td></tr>
				<tr><th scope="row"><label for="bs-store-remove-reason"><?php esc_html_e( 'Reason', 'bs-store' ); ?></label></th><td><?php $bs_store_select( 'reason', 'bs-store-remove-reason', $bs_store['reasons_out'], $bs_store['default_out'] ); ?></td></tr>
			</table>
			<p><button type="submit" class="button"><?php esc_html_e( 'Remove stock', 'bs-store' ); ?></button></p>
		</form>

		<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Move stock', 'bs-store' ); ?></h2>
			<?php $bs_store_hidden(); ?>
			<input type="hidden" name="operation" value="transfer">
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="bs-store-move-from"><?php esc_html_e( 'From warehouse', 'bs-store' ); ?></label></th><td><?php $bs_store_select( 'id_warehouse', 'bs-store-move-from', $bs_store_warehouse_options, 0 ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-move-usable"><?php esc_html_e( 'Take from what can be sold', 'bs-store' ); ?></label></th><td><input type="checkbox" id="bs-store-move-usable" name="usable" value="1" checked></td></tr>
				<tr><th scope="row"><label for="bs-store-move-to"><?php esc_html_e( 'To warehouse', 'bs-store' ); ?></label></th><td><?php $bs_store_select( 'id_warehouse_to', 'bs-store-move-to', $bs_store_warehouse_options, 0 ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-move-usable-to"><?php esc_html_e( 'Can be sold there', 'bs-store' ); ?></label></th><td><input type="checkbox" id="bs-store-move-usable-to" name="usable_to" value="1" checked aria-describedby="bs-store-move-help"><p class="description" id="bs-store-move-help"><?php esc_html_e( 'Choose the same warehouse with a different tick to put goods aside or back on sale.', 'bs-store' ); ?></p></td></tr>
				<tr><th scope="row"><label for="bs-store-move-quantity"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></label></th><td><input type="number" min="1" step="1" id="bs-store-move-quantity" name="quantity" required></td></tr>
			</table>
			<p><button type="submit" class="button"><?php esc_html_e( 'Move stock', 'bs-store' ); ?></button></p>
		</form>
	<?php endif; ?>
<?php endif; ?>
</div>
