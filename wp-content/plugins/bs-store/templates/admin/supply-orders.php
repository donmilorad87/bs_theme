<?php
/**
 * Supply orders: the list, or one order with its head, product lines, state and receipt forms.
 *
 * Expects $bs_store: view (list | edit), slug, nonce, notice, states (SupplyOrderState[]);
 * list: rows (SupplyOrder[]), pages, paged, warehouses (id => name);
 * edit: order, lines (SupplyOrderDetail[]), editable, receivable, state, next (id => name), suppliers, warehouses, currencies, products (key => label).
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_base   = add_query_arg( 'page', $bs_store['slug'], admin_url( 'admin.php' ) );
$bs_store_states = array();
foreach ( $bs_store['states'] as $bs_store_state ) {
	$bs_store_states[ $bs_store_state->id() ] = $bs_store_state;
}
$bs_store_money = static fn( $value ): string => number_format_i18n( (float) $value, 2 );
?>
<div class="wrap bs-admin-page">
<?php if ( 'list' === $bs_store['view'] ) : ?>
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Supply Orders', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button button-primary" href="<?php echo esc_url( add_query_arg( 'action', 'new', $bs_store_base ) ); ?>"><?php esc_html_e( 'New supply order', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'Orders of goods from your suppliers. Goods you receive go into the order’s warehouse at the order’s prices.', 'bs-store' ); ?></p>
	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Reference', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Supplier', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Warehouse', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'State', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Expected delivery', 'bs-store' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Total (tax incl.)', 'bs-store' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( array() === $bs_store['rows'] ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'Nothing here yet.', 'bs-store' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $bs_store['rows'] as $bs_store_row ) : ?>
				<?php
				$bs_store_state = $bs_store_states[ (int) $bs_store_row->get( 'id_supply_order_state' ) ] ?? null;
				$bs_store_date  = substr( (string) $bs_store_row->get( 'date_delivery_expected' ), 0, 10 );
				?>
				<tr>
					<td>
						<a href="
						<?php
						echo esc_url(
							add_query_arg(
								array(
									'action' => 'edit',
									'id'     => $bs_store_row->id(),
								),
								$bs_store_base
							)
						);
						?>
						"><strong><?php echo esc_html( (string) $bs_store_row->get( 'reference' ) ); ?></strong></a>
					</td>
					<td><?php echo esc_html( (string) $bs_store_row->get( 'supplier_name' ) ); ?></td>
					<td><?php echo esc_html( $bs_store['warehouses'][ (int) $bs_store_row->get( 'id_warehouse' ) ] ?? '—' ); ?></td>
					<td><?php echo esc_html( null !== $bs_store_state ? (string) $bs_store_state->get( 'name' ) : '—' ); ?></td>
					<td><?php echo esc_html( '0000-00-00' === $bs_store_date ? '' : $bs_store_date ); ?></td>
					<td><?php echo esc_html( $bs_store_money( $bs_store_row->get( 'total_ti' ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php require __DIR__ . '/stock-pager.php'; ?>
<?php else : ?>
	<?php
	$bs_store_order = $bs_store['order'];
	$bs_store_date  = substr( (string) $bs_store_order->get( 'date_delivery_expected' ), 0, 10 );
	$bs_store_dis   = $bs_store['editable'] ? '' : ' disabled';
	$bs_store_sel   = static function ( string $name, array $options, int $selected, string $disabled ): void {
		echo '<select id="bs-store-so-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"' . esc_attr( $disabled ) . '>';
		echo '<option value="0">' . esc_html__( 'Choose…', 'bs-store' ) . '</option>';
		foreach ( $options as $bs_store_value => $bs_store_label ) {
			echo '<option value="' . esc_attr( (string) $bs_store_value ) . '"' . selected( $selected, (int) $bs_store_value, false ) . '>' . esc_html( $bs_store_label ) . '</option>';
		}
		echo '</select>';
	};
	?>
	<div class="bs-admin-header">
		<h1><?php echo esc_html( 0 === $bs_store_order->id() ? __( 'New supply order', 'bs-store' ) : (string) $bs_store_order->get( 'reference' ) ); ?></h1>
		<div class="bs-admin-header__actions">
			<a class="button" href="<?php echo esc_url( $bs_store_base ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="bs_store_supply_order_save">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_order->id() ); ?>">
		<?php wp_nonce_field( $bs_store['nonce'] ); ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Order', 'bs-store' ); ?></h2>
			<?php if ( null !== $bs_store['state'] ) : ?>
				<p><?php esc_html_e( 'State:', 'bs-store' ); ?> <strong><?php echo esc_html( (string) $bs_store['state']->get( 'name' ) ); ?></strong></p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="bs-store-so-reference"><?php esc_html_e( 'Reference', 'bs-store' ); ?></label></th><td><input type="text" id="bs-store-so-reference" name="reference" maxlength="64" required value="<?php echo esc_attr( (string) $bs_store_order->get( 'reference' ) ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td></tr>
				<tr><th scope="row"><label for="bs-store-so-id_supplier"><?php esc_html_e( 'Supplier', 'bs-store' ); ?></label></th><td><?php $bs_store_sel( 'id_supplier', $bs_store['suppliers'], (int) $bs_store_order->get( 'id_supplier' ), $bs_store_dis ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-so-id_warehouse"><?php esc_html_e( 'Warehouse', 'bs-store' ); ?></label></th><td><?php $bs_store_sel( 'id_warehouse', $bs_store['warehouses'], (int) $bs_store_order->get( 'id_warehouse' ), $bs_store_dis ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-so-id_currency"><?php esc_html_e( 'Currency', 'bs-store' ); ?></label></th><td><?php $bs_store_sel( 'id_currency', $bs_store['currencies'], (int) $bs_store_order->get( 'id_currency' ), $bs_store_dis ); ?></td></tr>
				<tr><th scope="row"><label for="bs-store-so-date"><?php esc_html_e( 'Expected delivery', 'bs-store' ); ?></label></th><td><input type="date" id="bs-store-so-date" name="date_delivery_expected" value="<?php echo esc_attr( '0000-00-00' === $bs_store_date ? '' : $bs_store_date ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td></tr>
				<tr><th scope="row"><label for="bs-store-so-discount"><?php esc_html_e( 'Order discount (%)', 'bs-store' ); ?></label></th><td><input type="text" inputmode="decimal" id="bs-store-so-discount" name="discount_rate" value="<?php echo esc_attr( (string) (float) $bs_store_order->get( 'discount_rate' ) ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td></tr>
			</table>
		</div>

		<?php if ( $bs_store_order->id() > 0 ) : ?>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Products', 'bs-store' ); ?></h2>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Product', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Quantity', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Unit price (tax excl.)', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Discount (%)', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tax (%)', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Total (tax excl.)', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Received', 'bs-store' ); ?></th>
							<?php if ( $bs_store['editable'] ) : ?>
								<th scope="col"><?php esc_html_e( 'Remove', 'bs-store' ); ?></th>
							<?php endif; ?>
						</tr>
					</thead>
					<tbody>
						<?php if ( array() === $bs_store['lines'] ) : ?>
							<tr><td colspan="8"><?php esc_html_e( 'No products yet. Add one below.', 'bs-store' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
							<?php $bs_store_key = 'lines[' . $bs_store_line->id() . ']'; ?>
							<tr>
								<td><?php echo esc_html( (string) $bs_store_line->get( 'name' ) ); ?></td>
								<td><input type="number" min="1" step="1" class="small-text" name="<?php echo esc_attr( $bs_store_key . '[quantity]' ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'bs-store' ); ?>" value="<?php echo esc_attr( (string) $bs_store_line->get( 'quantity_expected' ) ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td>
								<td><input type="text" inputmode="decimal" class="small-text" name="<?php echo esc_attr( $bs_store_key . '[unit_price_te]' ); ?>" aria-label="<?php esc_attr_e( 'Unit price (tax excl.)', 'bs-store' ); ?>" value="<?php echo esc_attr( (string) (float) $bs_store_line->get( 'unit_price_te' ) ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td>
								<td><input type="text" inputmode="decimal" class="small-text" name="<?php echo esc_attr( $bs_store_key . '[discount_rate]' ); ?>" aria-label="<?php esc_attr_e( 'Discount (%)', 'bs-store' ); ?>" value="<?php echo esc_attr( (string) (float) $bs_store_line->get( 'discount_rate' ) ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td>
								<td><input type="text" inputmode="decimal" class="small-text" name="<?php echo esc_attr( $bs_store_key . '[tax_rate]' ); ?>" aria-label="<?php esc_attr_e( 'Tax (%)', 'bs-store' ); ?>" value="<?php echo esc_attr( (string) (float) $bs_store_line->get( 'tax_rate' ) ); ?>"<?php echo esc_attr( $bs_store_dis ); ?>></td>
								<td><?php echo esc_html( $bs_store_money( $bs_store_line->get( 'price_with_order_discount_te' ) ) ); ?></td>
								<td><?php echo esc_html( $bs_store_line->get( 'quantity_received' ) . ' / ' . $bs_store_line->get( 'quantity_expected' ) ); ?></td>
								<?php if ( $bs_store['editable'] ) : ?>
									<td><input type="checkbox" name="<?php echo esc_attr( $bs_store_key . '[remove]' ); ?>" value="1" aria-label="<?php esc_attr_e( 'Remove', 'bs-store' ); ?>"></td>
								<?php endif; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $bs_store['editable'] ) : ?>
					<p>
						<label for="bs-store-so-new-product"><?php esc_html_e( 'Add a product', 'bs-store' ); ?></label>
						<select id="bs-store-so-new-product" name="new_product">
							<option value=""><?php esc_html_e( 'Choose…', 'bs-store' ); ?></option>
							<?php foreach ( $bs_store['products'] as $bs_store_value => $bs_store_label ) : ?>
								<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>"><?php echo esc_html( $bs_store_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="description"><?php esc_html_e( 'Only products that use warehouses can be ordered.', 'bs-store' ); ?></p>
				<?php endif; ?>
				<p>
					<?php
					/* translators: 1: total without tax, 2: tax, 3: total with tax. */
					echo esc_html( sprintf( __( 'Total %1$s + tax %2$s = %3$s', 'bs-store' ), $bs_store_money( $bs_store_order->get( 'total_with_discount_te' ) ), $bs_store_money( $bs_store_order->get( 'total_tax' ) ), $bs_store_money( $bs_store_order->get( 'total_ti' ) ) ) );
					?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( $bs_store['editable'] ) : ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
		<?php endif; ?>
	</form>

	<?php if ( array() !== $bs_store['next'] ) : ?>
		<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Change state', 'bs-store' ); ?></h2>
			<input type="hidden" name="action" value="bs_store_supply_order_state">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_order->id() ); ?>">
			<?php wp_nonce_field( $bs_store['nonce'] ); ?>
			<label for="bs-store-so-state"><?php esc_html_e( 'New state', 'bs-store' ); ?></label>
			<select id="bs-store-so-state" name="id_supply_order_state">
				<?php foreach ( $bs_store['next'] as $bs_store_value => $bs_store_label ) : ?>
					<option value="<?php echo esc_attr( (string) $bs_store_value ); ?>"><?php echo esc_html( $bs_store_label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Change state', 'bs-store' ); ?></button>
			<p class="description"><?php esc_html_e( '"Received completely" puts every quantity still missing into the warehouse.', 'bs-store' ); ?></p>
		</form>
	<?php endif; ?>

	<?php if ( $bs_store['receivable'] && array() !== $bs_store['lines'] ) : ?>
		<form class="bs-admin-section" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<h2><?php esc_html_e( 'Receive goods', 'bs-store' ); ?></h2>
			<input type="hidden" name="action" value="bs_store_supply_order_receive">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_order->id() ); ?>">
			<?php wp_nonce_field( $bs_store['nonce'] ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $bs_store['lines'] as $bs_store_line ) : ?>
					<?php $bs_store_missing = max( 0, (int) $bs_store_line->get( 'quantity_expected' ) - (int) $bs_store_line->get( 'quantity_received' ) ); ?>
					<tr>
						<th scope="row"><label for="bs-store-so-receive-<?php echo esc_attr( (string) $bs_store_line->id() ); ?>"><?php echo esc_html( (string) $bs_store_line->get( 'name' ) ); ?></label></th>
						<td>
							<input type="number" min="0" step="1" class="small-text" id="bs-store-so-receive-<?php echo esc_attr( (string) $bs_store_line->id() ); ?>" name="received[<?php echo esc_attr( (string) $bs_store_line->id() ); ?>]" value="<?php echo esc_attr( (string) $bs_store_missing ); ?>">
							<?php
							/* translators: %d: quantity still expected. */
							echo esc_html( sprintf( __( '%d still expected', 'bs-store' ), $bs_store_missing ) );
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Receive', 'bs-store' ); ?></button></p>
		</form>
	<?php endif; ?>
<?php endif; ?>
</div>
