<?php
/**
 * Import from thirty bees or WooCommerce: connection, options, progress, report, undo.
 *
 * Expects $bs_store: kind (tb | wc), action (start of the form actions), step (connect | options | run | done | undo |
 * undone), state (without the password), imports, counts (label => rows), not_copied, steps, notice.
 *
 * @package BlazingSun\Store
 */

defined( 'ABSPATH' ) || exit;

$bs_store_state  = $bs_store['state'];
$bs_store_post   = admin_url( 'admin-post.php' );
$bs_store_woo    = 'wc' === $bs_store['kind'];
$bs_store_action = $bs_store['action'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( $bs_store_woo ? __( 'Import from WooCommerce', 'bs-store' ) : __( 'Import from thirty bees', 'bs-store' ) ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="alert"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php if ( 'connect' === $bs_store['step'] ) : ?>
		<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>" autocomplete="off">
			<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_action . '_connect' ); ?>">
			<?php wp_nonce_field( $bs_store_action . '_connect' ); ?>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( '1. The shop to copy', 'bs-store' ); ?></h2>
				<?php if ( $bs_store_woo ) : ?>
					<p class="description"><?php esc_html_e( 'Copies a whole WooCommerce shop — catalogue with images and variations, taxes, shipping zones, customers, coupons, orders and refunds — straight from its database. The old site is only read, never changed. Each registered customer gets a WordPress account on this site (no e-mail is sent, old passwords are not copied). The database details are kept only until the import ends.', 'bs-store' ); ?></p>
				<?php else : ?>
					<p class="description"><?php esc_html_e( 'Copies a whole thirty bees or PrestaShop 1.6 shop — settings, catalogue with images, carriers, customers, discounts, carts and orders — straight from its database. The old shop is only read, never changed. Each customer gets a WordPress account (no e-mail is sent). The database details are kept only until the import ends.', 'bs-store' ); ?></p>
				<?php endif; ?>
				<table class="form-table" role="presentation">
					<?php
					$bs_store_fields = array(
						'host'   => array( __( 'Database server', 'bs-store' ), 'localhost', $bs_store_woo ? __( 'Name or address of the database server of the old site (DB_HOST in its wp-config.php).', 'bs-store' ) : __( 'Name or address of the database server of the old shop (DB_SERVER in its config/settings.inc.php).', 'bs-store' ) ),
						'port'   => array( __( 'Port', 'bs-store' ), '3306', '' ),
						'name'   => array( __( 'Database name', 'bs-store' ), '', '' ),
						'user'   => array( __( 'Database user', 'bs-store' ), '', __( 'A user that may only read is enough.', 'bs-store' ) ),
						'prefix' => $bs_store_woo
							? array( __( 'Table prefix', 'bs-store' ), 'wp_', __( 'Usually wp_ ($table_prefix in wp-config.php).', 'bs-store' ) )
							: array( __( 'Table prefix', 'bs-store' ), 'tb_', __( 'Usually tb_ for thirty bees and ps_ for PrestaShop.', 'bs-store' ) ),
					);
					foreach ( $bs_store_fields as $bs_store_key => $bs_store_field ) :
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( 'bs-store-si-' . $bs_store_key ); ?>"><?php echo esc_html( $bs_store_field[0] ); ?></label></th>
							<td>
								<input type="<?php echo 'port' === $bs_store_key ? 'number' : 'text'; ?>" id="<?php echo esc_attr( 'bs-store-si-' . $bs_store_key ); ?>" name="<?php echo esc_attr( $bs_store_key ); ?>" value="<?php echo esc_attr( $bs_store_field[1] ); ?>" class="<?php echo 'port' === $bs_store_key ? 'small-text' : 'regular-text'; ?>" required>
								<?php if ( '' !== $bs_store_field[2] ) : ?>
									<p class="description"><?php echo esc_html( $bs_store_field[2] ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><label for="bs-store-si-pass"><?php esc_html_e( 'Password', 'bs-store' ); ?></label></th>
						<td><input type="password" id="bs-store-si-pass" name="pass" class="regular-text" autocomplete="new-password"></td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-si-url"><?php echo esc_html( $bs_store_woo ? __( 'Uploads address', 'bs-store' ) : __( 'Shop address', 'bs-store' ) ); ?></label></th>
						<td>
							<input type="url" id="bs-store-si-url" name="base_url" class="regular-text" placeholder="<?php echo esc_attr( $bs_store_woo ? 'https://shop.example.com/wp-content/uploads/' : 'https://shop.example.com/' ); ?>" aria-describedby="bs-store-si-url-help">
							<p class="description" id="bs-store-si-url-help"><?php echo esc_html( $bs_store_woo ? __( 'Address of the old site’s uploads folder. Images and download files are downloaded from here into the media library.', 'bs-store' ) : __( 'Images and files are downloaded from here into the media library.', 'bs-store' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-si-folder"><?php echo esc_html( $bs_store_woo ? __( 'Uploads folder on this server', 'bs-store' ) : __( 'Shop folder on this server', 'bs-store' ) ); ?></label></th>
						<td>
							<input type="text" id="bs-store-si-folder" name="folder" class="regular-text" placeholder="<?php echo esc_attr( $bs_store_woo ? '/var/www/shop/wp-content/uploads' : '/var/www/shop' ); ?>" aria-describedby="bs-store-si-folder-help">
							<p class="description" id="bs-store-si-folder-help"><?php esc_html_e( 'Only for a shop on the same server: images and files are copied from its folder instead of downloaded. Leave empty otherwise.', 'bs-store' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'bs-store' ); ?></th>
						<td>
							<p><label><input type="checkbox" name="keep_ids" value="1" checked> <?php esc_html_e( 'Keep the old IDs where they are free, so order numbers, invoice numbers and product addresses stay the same', 'bs-store' ); ?></label></p>
							<?php if ( $bs_store_woo ) : ?>
								<p><label><input type="checkbox" name="settings" value="1"> <?php esc_html_e( 'Also copy the shop settings (store address, units, taxes on or off, guest checkout, default country and currency). Leave this off to keep this store’s settings.', 'bs-store' ); ?></label></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Connect and look', 'bs-store' ) ); ?>
			</div>
		</form>
		<?php foreach ( $bs_store['imports'] as $bs_store_source => $bs_store_rows ) : ?>
			<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>" class="bs-admin-section">
				<h2><?php esc_html_e( 'Earlier import', 'bs-store' ); ?></h2>
				<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_action . '_undo' ); ?>">
				<input type="hidden" name="source" value="<?php echo esc_attr( $bs_store_source ); ?>">
				<?php wp_nonce_field( $bs_store_action . '_undo' ); ?>
				<p>
					<?php
					/* translators: 1: import key, 2: rows recorded. */
					echo esc_html( sprintf( __( 'Import %1$s: %2$d rows, accounts and files recorded.', 'bs-store' ), $bs_store_source, $bs_store_rows ) );
					?>
				</p>
				<p><label><input type="checkbox" name="confirm" value="1"> <?php esc_html_e( 'Yes, delete everything this import added and put back what it changed. Orders, customers and products made since then that use imported rows are not removed.', 'bs-store' ); ?></label></p>
				<p class="submit"><button type="submit" class="button"><?php esc_html_e( 'Undo this import', 'bs-store' ); ?></button></p>
			</form>
		<?php endforeach; ?>

	<?php elseif ( 'options' === $bs_store['step'] ) : ?>
		<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_action . '_start' ); ?>">
			<?php wp_nonce_field( $bs_store_action . '_start' ); ?>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( '2. What will be copied', 'bs-store' ); ?></h2>
				<?php if ( $bs_store_woo ) : ?>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: WooCommerce version, 2: where orders are kept. */
								__( 'WooCommerce %1$s; orders are read from %2$s.', 'bs-store' ),
								(string) $bs_store_state['version'],
								$bs_store_state['hpos'] ? __( 'its order tables (high-performance order storage)', 'bs-store' ) : __( 'posts (the older order storage)', 'bs-store' )
							)
						);
						?>
					</p>
				<?php endif; ?>
				<table class="wp-list-table widefat striped">
					<thead><tr><th scope="col"><?php echo esc_html( $bs_store_woo ? __( 'What', 'bs-store' ) : __( 'Table', 'bs-store' ) ); ?></th><th scope="col"><?php echo esc_html( $bs_store_woo ? __( 'In the old shop', 'bs-store' ) : __( 'Rows (estimate)', 'bs-store' ) ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $bs_store['counts'] as $bs_store_table => $bs_store_rows ) : ?>
							<tr><td><?php echo esc_html( (string) $bs_store_table ); ?></td><td><?php echo esc_html( (string) $bs_store_rows ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description">
					<?php
					/* translators: %d: number of tables. */
					echo esc_html( sprintf( __( 'In all %d kinds of rows are copied, in an order that keeps every link between them. Run a dry run first: it reads everything and tells what would be created, updated or left out, without writing anything.', 'bs-store' ), count( $bs_store['steps'] ) ) );
					?>
				</p>
				<?php if ( ! $bs_store_woo ) : ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bs-store-si-lang"><?php esc_html_e( 'Language of the texts', 'bs-store' ); ?></label></th>
						<td>
							<select id="bs-store-si-lang" name="lang" aria-describedby="bs-store-si-lang-help">
								<?php foreach ( $bs_store_state['languages'] as $bs_store_id => $bs_store_name ) : ?>
									<option value="<?php echo esc_attr( (string) $bs_store_id ); ?>" <?php selected( (int) $bs_store_state['lang'], (int) $bs_store_id ); ?>><?php echo esc_html( $bs_store_name ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description" id="bs-store-si-lang-help"><?php esc_html_e( 'The store keeps each name and description once. Texts in the other languages are not copied; translate them later in the theme’s Languages page.', 'bs-store' ); ?></p>
						</td>
					</tr>
				</table>
				<?php endif; ?>
				<p class="submit">
					<button type="submit" name="mode" value="dry" class="button button-primary"><?php esc_html_e( 'Dry run', 'bs-store' ); ?></button>
					<button type="submit" name="mode" value="real" class="button"><?php esc_html_e( 'Import now', 'bs-store' ); ?></button>
					<button type="submit" class="button" form="bs-store-si-close"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></button>
				</p>
			</div>
		</form>
		<?php require __DIR__ . '/shop-import-skipped.php'; ?>

	<?php elseif ( 'run' === $bs_store['step'] || 'undo' === $bs_store['step'] ) : ?>
		<?php
		$bs_store_undo  = 'undo' === $bs_store['step'];
		$bs_store_max   = $bs_store_undo ? max( 1, (int) $bs_store_state['total'] ) : count( $bs_store['steps'] );
		$bs_store_value = $bs_store_undo ? (int) $bs_store_state['handled'] : (int) $bs_store_state['index'];
		?>
		<div class="bs-admin-section">
			<h2><?php echo esc_html( $bs_store_undo ? __( 'Taking the import back…', 'bs-store' ) : ( $bs_store_state['dry'] ? __( 'Dry run…', 'bs-store' ) : __( 'Importing…', 'bs-store' ) ) ); ?></h2>
			<progress max="<?php echo esc_attr( (string) $bs_store_max ); ?>" value="<?php echo esc_attr( (string) $bs_store_value ); ?>" class="bs-store-import-progress" aria-label="<?php esc_attr_e( 'Progress', 'bs-store' ); ?>"></progress>
			<p role="status">
				<?php
				echo esc_html(
					$bs_store_undo
						/* translators: 1: rows done, 2: rows in all. */
						? sprintf( __( '%1$d of %2$d recorded rows taken back.', 'bs-store' ), $bs_store_value, $bs_store_max )
						/* translators: 1: kind of rows, 2: rows read of that kind. */
						: sprintf( __( 'Now: %1$s (%2$d read).', 'bs-store' ), $bs_store['steps'][ $bs_store_value ] ?? '', (int) $bs_store_state['offset'] )
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>" data-bs-store-import-continue>
				<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_action . ( $bs_store_undo ? '_undo_chunk' : '_chunk' ) ); ?>">
				<?php wp_nonce_field( $bs_store_action . ( $bs_store_undo ? '_undo_chunk' : '_chunk' ) ); ?>
				<p class="description"><?php esc_html_e( 'This continues by itself. If it stops, click Continue.', 'bs-store' ); ?></p>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'bs-store' ); ?></button>
					<?php if ( ! $bs_store_undo ) : ?>
						<button type="submit" class="button" form="bs-store-si-close"><?php esc_html_e( 'Stop', 'bs-store' ); ?></button>
					<?php endif; ?>
				</p>
			</form>
		</div>

	<?php elseif ( 'undone' === $bs_store['step'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Import taken back', 'bs-store' ); ?></h2>
			<p role="status">
				<?php
				/* translators: 1: rows handled, 2: rows that failed. */
				echo esc_html( sprintf( __( '%1$d recorded rows handled, %2$d could not be taken back (see the PHP error log).', 'bs-store' ), (int) $bs_store_state['handled'], (int) $bs_store_state['failed'] ) );
				?>
			</p>
			<p class="submit"><button type="submit" class="button button-primary" form="bs-store-si-close"><?php esc_html_e( 'Close', 'bs-store' ); ?></button></p>
		</div>

	<?php else : ?>
		<div class="bs-admin-section">
			<h2><?php echo esc_html( $bs_store_state['dry'] ? __( 'Dry run finished: nothing was written', 'bs-store' ) : __( 'Import finished', 'bs-store' ) ); ?></h2>
			<table class="wp-list-table widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Table', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Read', 'bs-store' ); ?></th>
						<th scope="col"><?php echo esc_html( $bs_store_state['dry'] ? __( 'Would be created', 'bs-store' ) : __( 'Created', 'bs-store' ) ); ?></th>
						<th scope="col"><?php echo esc_html( $bs_store_state['dry'] ? __( 'Would be updated', 'bs-store' ) : __( 'Updated', 'bs-store' ) ); ?></th>
						<th scope="col"><?php esc_html_e( 'Left out', 'bs-store' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Problems', 'bs-store' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $bs_store_state['report'] as $bs_store_table => $bs_store_counts ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $bs_store_table ); ?></th>
							<td><?php echo esc_html( (string) ( $bs_store_counts['read'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) ( $bs_store_counts['created'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) ( $bs_store_counts['updated'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) ( $bs_store_counts['skipped'] ?? 0 ) ); ?></td>
							<td>
								<?php if ( ! empty( $bs_store_counts['problems'] ) ) : ?>
									<details>
										<summary><?php echo esc_html( (string) $bs_store_counts['problem_count'] ); ?></summary>
										<ul>
											<?php foreach ( $bs_store_counts['problems'] as $bs_store_problem ) : ?>
												<li><?php echo esc_html( $bs_store_problem ); ?></li>
											<?php endforeach; ?>
										</ul>
									</details>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $bs_store_state['dry'] ) : ?>
				<form method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_action . '_start' ); ?>">
					<input type="hidden" name="mode" value="real">
					<?php if ( ! $bs_store_woo ) : ?>
						<input type="hidden" name="lang" value="<?php echo esc_attr( (string) $bs_store_state['lang'] ); ?>">
					<?php endif; ?>
					<?php wp_nonce_field( $bs_store_action . '_start' ); ?>
					<p class="submit">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Import now', 'bs-store' ); ?></button>
						<button type="submit" class="button" form="bs-store-si-close"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></button>
					</p>
				</form>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Running the import again updates the copied rows instead of adding them twice. To take it back, close this report: the import is listed with an Undo button.', 'bs-store' ); ?></p>
				<p class="submit"><button type="submit" class="button button-primary" form="bs-store-si-close"><?php esc_html_e( 'Close', 'bs-store' ); ?></button></p>
			<?php endif; ?>
		</div>
		<?php require __DIR__ . '/shop-import-skipped.php'; ?>
	<?php endif; ?>

	<form id="bs-store-si-close" method="post" action="<?php echo esc_url( $bs_store_post ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $bs_store_action . '_close' ); ?>">
		<?php wp_nonce_field( $bs_store_action . '_close' ); ?>
	</form>
</div>
