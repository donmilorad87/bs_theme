<?php
/**
 * CSV import page: upload, column mapping, progress and result.
 *
 * Expects $bs_store: step (upload | map | run | done), state, entities, columns, preview, mapping, max_size, notice.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\CsvImportPage;
use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Service\CsvImport\ImportRunner;

defined( 'ABSPATH' ) || exit;

$bs_store_state  = $bs_store['state'];
$bs_store_entity = (string) ( $bs_store_state['entity'] ?? '' );
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'CSV Import', 'bs-store' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="alert"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php if ( 'upload' === $bs_store['step'] ) : ?>
		<div class="bs-store-aside">
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_import_upload">
			<?php wp_nonce_field( 'bs_store_import_upload' ); ?>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( '1. Choose a file', 'bs-store' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bs-store-import-entity"><?php esc_html_e( 'What to import', 'bs-store' ); ?></label></th>
						<td>
							<select id="bs-store-import-entity" name="entity">
								<?php foreach ( $bs_store['entities'] as $bs_store_key => $bs_store_label ) : ?>
									<option value="<?php echo esc_attr( $bs_store_key ); ?>"><?php echo esc_html( $bs_store_label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Not sure which columns a file needs? Download a sample file on the right.', 'bs-store' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-import-file"><?php esc_html_e( 'CSV file', 'bs-store' ); ?></label></th>
						<td>
							<input type="file" id="bs-store-import-file" name="file" accept=".csv,.txt,text/csv,text/plain" required aria-describedby="bs-store-import-file-help">
							<p class="description" id="bs-store-import-file-help">
								<?php
								/* translators: %s: largest file size, e.g. 64 MB. */
								echo esc_html( sprintf( __( 'A .csv or .txt file saved as UTF-8 (Windows encoding is converted). Up to %s.', 'bs-store' ), size_format( $bs_store['max_size'] ) ) );
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-import-separator"><?php esc_html_e( 'Field separator', 'bs-store' ); ?></label></th>
						<td><input type="text" id="bs-store-import-separator" name="separator" value=";" maxlength="1" class="small-text" aria-describedby="bs-store-import-separator-help">
							<p class="description" id="bs-store-import-separator-help"><?php esc_html_e( 'The character between two columns, for example ; or ,', 'bs-store' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-import-multiple"><?php esc_html_e( 'Multiple value separator', 'bs-store' ); ?></label></th>
						<td><input type="text" id="bs-store-import-multiple" name="multiple_separator" value="," maxlength="1" class="small-text" aria-describedby="bs-store-import-multiple-help">
							<p class="description" id="bs-store-import-multiple-help"><?php esc_html_e( 'The character between several values in one cell, such as categories, tags or image addresses.', 'bs-store' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Options', 'bs-store' ); ?></th>
						<td>
							<fieldset class="bs-store-switch-list">
								<legend class="screen-reader-text"><?php esc_html_e( 'Options', 'bs-store' ); ?></legend>
								<?php
								$bs_store_options = array(
									'delete_all'    => __( 'Delete all existing rows of this kind before the import', 'bs-store' ),
									'reference_key' => __( 'Products: use the reference to find existing products (instead of the ID)', 'bs-store' ),
									'force_ids'     => __( 'Give new rows the ID from the file', 'bs-store' ),
									'send_emails'   => __( 'Customers: send new customers the e-mail to set their password', 'bs-store' ),
								);
								?>
								<?php foreach ( $bs_store_options as $bs_store_name => $bs_store_text ) : ?>
									<span class="bs-store-switch-row">
										<?php echo SwitchField::html( 'bs-store-import-' . $bs_store_name, $bs_store_name, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?>
										<label for="<?php echo esc_attr( 'bs-store-import-' . $bs_store_name ); ?>"><?php echo esc_html( $bs_store_text ); ?></label>
									</span>
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Next: check the columns', 'bs-store' ) ); ?>
			</div>
		</form>
		<aside class="bs-admin-section" aria-labelledby="bs-store-import-samples">
			<h2 id="bs-store-import-samples"><?php esc_html_e( 'Sample files', 'bs-store' ); ?></h2>
			<div class="bs-admin-notice bs-admin-notice--info"><?php esc_html_e( 'Each sample holds every column the import knows, with one example row. Fill it in with a spreadsheet and save it as CSV.', 'bs-store' ); ?></div>
			<ul class="bs-store-linklist">
				<?php foreach ( $bs_store['entities'] as $bs_store_key => $bs_store_label ) : ?>
					<li><a href="<?php echo esc_url( CsvImportPage::sample_url( $bs_store_key ) ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span>
					<?php
					/* translators: %s: kind of rows, e.g. Products. */
					echo esc_html( sprintf( __( 'Sample %s file', 'bs-store' ), $bs_store_label ) );
					?>
					</a></li>
				<?php endforeach; ?>
			</ul>
		</aside>
		</div>
	<?php elseif ( 'map' === $bs_store['step'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_import_start">
			<?php wp_nonce_field( 'bs_store_import_start' ); ?>
			<div class="bs-admin-section">
				<h2>
					<?php
					/* translators: 1: kind of import, e.g. Products, 2: file name. */
					echo esc_html( sprintf( __( '2. Match the columns: %1$s from %2$s', 'bs-store' ), $bs_store['entities'][ $bs_store_entity ] ?? '', $bs_store_state['name'] ) );
					?>
				</h2>
				<p class="description"><?php esc_html_e( 'Above each column, choose the field it holds. Fields marked with * are required. The first lines of the file are shown.', 'bs-store' ); ?></p>
				<p>
					<label for="bs-store-import-skip"><?php esc_html_e( 'Lines to skip at the top', 'bs-store' ); ?></label>
					<input type="number" id="bs-store-import-skip" name="skip" min="0" step="1" class="small-text" value="<?php echo esc_attr( (string) $bs_store_state['skip'] ); ?>">
				</p>
				<div class="bs-store-import-preview">
					<table class="wp-list-table widefat striped">
						<thead>
							<tr>
								<?php for ( $bs_store_i = 0; $bs_store_i < $bs_store['preview']['count']; $bs_store_i++ ) : ?>
									<th scope="col">
										<label class="screen-reader-text" for="<?php echo esc_attr( 'bs-store-map-' . $bs_store_i ); ?>">
											<?php
											/* translators: %d: column number. */
											echo esc_html( sprintf( __( 'Field of column %d', 'bs-store' ), $bs_store_i + 1 ) );
											?>
										</label>
										<select id="<?php echo esc_attr( 'bs-store-map-' . $bs_store_i ); ?>" name="mapping[<?php echo esc_attr( (string) $bs_store_i ); ?>]">
											<option value=""><?php esc_html_e( '— Skip this column —', 'bs-store' ); ?></option>
											<?php foreach ( $bs_store['columns'] as $bs_store_key => $bs_store_column ) : ?>
												<option value="<?php echo esc_attr( $bs_store_key ); ?>" <?php selected( $bs_store['mapping'][ $bs_store_i ] ?? '', $bs_store_key ); ?>><?php echo esc_html( $bs_store_column['label'] . ( $bs_store_column['required'] ? ' *' : '' ) ); ?></option>
											<?php endforeach; ?>
										</select>
									</th>
								<?php endfor; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $bs_store['preview']['rows'] as $bs_store_row ) : ?>
								<tr>
									<?php for ( $bs_store_i = 0; $bs_store_i < $bs_store['preview']['count']; $bs_store_i++ ) : ?>
										<td><?php echo esc_html( mb_strimwidth( (string) ( $bs_store_row[ $bs_store_i ] ?? '' ), 0, 80, '…' ) ); ?></td>
									<?php endfor; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php if ( ! empty( $bs_store_state['delete_all'] ) ) : ?>
					<p class="bs-admin-notice bs-admin-notice--warning">
						<label><input type="checkbox" name="delete_confirm" value="1">
							<?php
							/* translators: %s: kind of import, e.g. Products. */
							echo esc_html( sprintf( __( 'Yes, delete all existing %s before the import. This cannot be undone.', 'bs-store' ), mb_strtolower( $bs_store['entities'][ $bs_store_entity ] ?? '' ) ) );
							?>
						</label>
					</p>
				<?php endif; ?>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Import', 'bs-store' ); ?></button>
					<button type="submit" class="button" form="bs-store-import-cancel"><?php esc_html_e( 'Cancel', 'bs-store' ); ?></button>
				</p>
			</div>
		</form>
	<?php elseif ( 'run' === $bs_store['step'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Importing…', 'bs-store' ); ?></h2>
			<progress max="<?php echo esc_attr( (string) max( 1, (int) $bs_store_state['size'] ) ); ?>" value="<?php echo esc_attr( (string) $bs_store_state['offset'] ); ?>" class="bs-store-import-progress" aria-label="<?php esc_attr_e( 'Import progress', 'bs-store' ); ?>"></progress>
			<p role="status">
				<?php
				/* translators: 1: lines read, 2: created, 3: updated, 4: skipped. */
				echo esc_html( sprintf( __( '%1$d lines read: %2$d created, %3$d updated, %4$d skipped.', 'bs-store' ), $bs_store_state['line'], $bs_store_state['created'], $bs_store_state['updated'], $bs_store_state['skipped'] ) );
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-bs-store-import-continue>
				<input type="hidden" name="action" value="bs_store_import_chunk">
				<?php wp_nonce_field( 'bs_store_import_chunk' ); ?>
				<p class="description"><?php esc_html_e( 'The import continues by itself. If it stops, click Continue.', 'bs-store' ); ?></p>
				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue', 'bs-store' ); ?></button>
					<button type="submit" class="button" form="bs-store-import-cancel" data-bs-store-confirm="<?php esc_attr_e( 'Stop the import? Lines already imported stay.', 'bs-store' ); ?>"><?php esc_html_e( 'Stop', 'bs-store' ); ?></button>
				</p>
			</form>
		</div>
	<?php else : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Import finished', 'bs-store' ); ?></h2>
			<p role="status">
				<?php
				/* translators: 1: created, 2: updated, 3: skipped. */
				echo esc_html( sprintf( __( '%1$d created, %2$d updated, %3$d skipped.', 'bs-store' ), $bs_store_state['created'], $bs_store_state['updated'], $bs_store_state['skipped'] ) );
				?>
			</p>
			<?php if ( array() !== $bs_store_state['errors'] ) : ?>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Line', 'bs-store' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Problem', 'bs-store' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_store_state['errors'] as $bs_store_error ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $bs_store_error[0] ); ?></td>
								<td><?php echo esc_html( (string) $bs_store_error[1] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( count( $bs_store_state['errors'] ) >= ImportRunner::MAX_ERRORS ) : ?>
					<p class="description">
						<?php
						/* translators: %d: number of problems shown. */
						echo esc_html( sprintf( __( 'Only the first %d problems are shown.', 'bs-store' ), ImportRunner::MAX_ERRORS ) );
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
			<p class="submit"><button type="submit" class="button button-primary" form="bs-store-import-cancel"><?php esc_html_e( 'New import', 'bs-store' ); ?></button></p>
		</div>
	<?php endif; ?>

	<?php if ( 'upload' !== $bs_store['step'] ) : ?>
		<form id="bs-store-import-cancel" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_import_cancel">
			<?php wp_nonce_field( 'bs_store_import_cancel' ); ?>
		</form>
	<?php endif; ?>
</div>
