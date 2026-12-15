<?php
/**
 * Webservice page: list of keys, or the form of one key with its permissions grid.
 *
 * Expects $bs_store: enabled, api_url, notice, url (callable), form, account, grid, resources, methods, new_key, accounts.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Pages\WebservicePage;

defined( 'ABSPATH' ) || exit;

$bs_store_account = $bs_store['account'];
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Webservice', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php if ( $bs_store['form'] ) : ?>
				<a class="button" href="<?php echo esc_url( $bs_store['url']() ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
			<?php else : ?>
				<a class="button button-primary" href="<?php echo esc_url( $bs_store['url']( array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add new key', 'bs-store' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( ! $bs_store['enabled'] ) : ?>
		<div class="notice notice-warning inline"><p>
			<?php esc_html_e( 'The webservice is off: no key can connect.', 'bs-store' ); ?>
			<a href="<?php echo esc_url( add_query_arg( 'page', 'bs-store-advanced-settings', admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Switch it on in Advanced Settings.', 'bs-store' ); ?></a>
		</p></div>
	<?php endif; ?>
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php if ( '' !== $bs_store['new_key'] ) : ?>
		<div class="bs-admin-section">
			<h2><?php esc_html_e( 'Your new key', 'bs-store' ); ?></h2>
			<p><code id="bs-store-new-key"><?php echo esc_html( $bs_store['new_key'] ); ?></code></p>
			<p class="description"><?php esc_html_e( 'Copy it now: it is shown only this once. The store keeps only a fingerprint of it. If you lose it, delete this key and add a new one.', 'bs-store' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $bs_store['form'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_webservice_save">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $bs_store_account->id() ); ?>">
			<?php wp_nonce_field( 'bs-store-webservice' ); ?>
			<div class="bs-admin-section">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bs-store-ws-description"><?php esc_html_e( 'Description', 'bs-store' ); ?></label></th>
						<td>
							<textarea id="bs-store-ws-description" name="description" rows="3" class="large-text" aria-describedby="bs-store-ws-description-help"><?php echo esc_textarea( (string) $bs_store_account->get( 'description' ) ); ?></textarea>
							<p class="description" id="bs-store-ws-description-help"><?php esc_html_e( 'Who uses this key, for example "ERP of the warehouse".', 'bs-store' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bs-store-ws-active"><?php esc_html_e( 'Enabled', 'bs-store' ); ?></label></th>
						<td><input type="checkbox" id="bs-store-ws-active" name="active" value="1" <?php checked( 1, $bs_store_account->get( 'active' ) ); ?>></td>
					</tr>
				</table>
			</div>

			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Permissions', 'bs-store' ); ?></h2>
				<p class="description"><?php esc_html_e( 'GET reads, POST adds, PUT changes and DELETE removes.', 'bs-store' ); ?></p>
				<table class="wp-list-table widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Resource', 'bs-store' ); ?></th>
							<?php foreach ( $bs_store['methods'] as $bs_store_method ) : ?>
								<th scope="col"><?php echo esc_html( $bs_store_method ); ?></th>
							<?php endforeach; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $bs_store['resources'] as $bs_store_resource ) : ?>
							<tr>
								<th scope="row"><?php echo esc_html( $bs_store_resource ); ?></th>
								<?php foreach ( $bs_store['methods'] as $bs_store_method ) : ?>
									<td>
										<input type="checkbox" name="permissions[<?php echo esc_attr( $bs_store_resource ); ?>][]" value="<?php echo esc_attr( $bs_store_method ); ?>" aria-label="<?php echo esc_attr( $bs_store_resource . ' ' . $bs_store_method ); ?>" <?php checked( in_array( $bs_store_method, $bs_store['grid'][ $bs_store_resource ] ?? array(), true ) ); ?>>
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php submit_button( 0 === $bs_store_account->id() ? __( 'Create key', 'bs-store' ) : __( 'Save', 'bs-store' ) ); ?>
		</form>
	<?php else : ?>
		<div class="bs-admin-section">
			<p>
				<?php esc_html_e( 'Address of the API:', 'bs-store' ); ?> <code><?php echo esc_html( $bs_store['api_url'] ); ?></code>
			</p>
			<p class="description"><?php esc_html_e( 'Send the key as the HTTP Basic user name (no password) or in the X-BS-Store-Key header. Answers are JSON.', 'bs-store' ); ?></p>
		</div>
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Description', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Enabled', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( array() === $bs_store['accounts'] ) : ?>
					<tr><td colspan="2"><?php esc_html_e( 'No keys yet.', 'bs-store' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $bs_store['accounts'] as $bs_store_row ) : ?>
					<tr>
						<td>
							<strong><a href="
							<?php
							echo esc_url(
								$bs_store['url'](
									array(
										'action' => 'edit',
										'id'     => $bs_store_row->id(),
									)
								)
							);
							?>
												"><?php echo esc_html( '' !== $bs_store_row->get( 'description' ) ? (string) $bs_store_row->get( 'description' ) : __( '(no description)', 'bs-store' ) ); ?></a></strong>
							<div class="row-actions">
								<span class="edit"><a href="
								<?php
								echo esc_url(
									$bs_store['url'](
										array(
											'action' => 'edit',
											'id'     => $bs_store_row->id(),
										)
									)
								);
								?>
															"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a> | </span>
								<span class="delete"><a class="submitdelete" href="<?php echo esc_url( WebservicePage::delete_url( $bs_store_row->id() ) ); ?>" data-bs-store-confirm="<?php esc_attr_e( 'Delete this key? Programs using it can no longer connect.', 'bs-store' ); ?>"><?php esc_html_e( 'Delete', 'bs-store' ); ?></a></span>
							</div>
						</td>
						<td><?php echo 1 === $bs_store_row->get( 'active' ) ? esc_html__( 'Yes', 'bs-store' ) : esc_html__( 'No', 'bs-store' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
