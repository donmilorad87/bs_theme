<?php
/**
 * Payment methods page: the list of methods, or the form of one (switch, settings, restrictions).
 *
 * Expects $bs_store: url (callable), notice, methods (id, title, description, active), method (array or null).
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\SwitchField;

defined( 'ABSPATH' ) || exit;

$bs_store_method = $bs_store['method'];
$bs_store_kinds  = array(
	'currency' => __( 'Currencies', 'bs-store' ),
	'group'    => __( 'Customer groups', 'bs-store' ),
	'country'  => __( 'Countries (of the invoice address)', 'bs-store' ),
	'carrier'  => __( 'Carriers', 'bs-store' ),
);
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( null === $bs_store_method ? __( 'Payment Methods', 'bs-store' ) : $bs_store_method['title'] ); ?></h1>
		<?php if ( null !== $bs_store_method ) : ?>
			<div class="bs-admin-header__actions">
				<a class="button" href="<?php echo esc_url( $bs_store['url']() ); ?>"><?php esc_html_e( 'Back to list', 'bs-store' ); ?></a>
			</div>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<?php if ( null === $bs_store_method ) : ?>
		<div class="bs-admin-section">
			<p class="description"><?php esc_html_e( 'The ways your customers can pay. Switch a method on and fill in its settings; limit it to some countries, carriers, customer groups or currencies if needed.', 'bs-store' ); ?></p>
		</div>
		<table class="wp-list-table widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Method', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Shown to customers', 'bs-store' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Enabled', 'bs-store' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $bs_store['methods'] as $bs_store_row ) : ?>
					<tr>
						<td>
							<strong><a href="<?php echo esc_url( $bs_store['url']( array( 'method' => $bs_store_row['id'] ) ) ); ?>"><?php echo esc_html( $bs_store_row['title'] ); ?></a></strong>
							<div class="row-actions"><span class="edit"><a href="<?php echo esc_url( $bs_store['url']( array( 'method' => $bs_store_row['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'bs-store' ); ?></a></span></div>
						</td>
						<td><?php echo esc_html( $bs_store_row['description'] ); ?></td>
						<td><?php echo $bs_store_row['active'] ? esc_html__( 'Yes', 'bs-store' ) : esc_html__( 'No', 'bs-store' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="bs_store_payment_save">
			<input type="hidden" name="method" value="<?php echo esc_attr( $bs_store_method['id'] ); ?>">
			<?php wp_nonce_field( 'bs-store-payment' ); ?>
			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Settings', 'bs-store' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bs-store-pay-active"><?php esc_html_e( 'Enabled', 'bs-store' ); ?></label></th>
						<td><?php echo SwitchField::html( 'bs-store-pay-active', 'active', (bool) $bs_store_method['active'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?></td>
					</tr>
					<?php foreach ( $bs_store_method['fields'] as $bs_store_key => $bs_store_field ) : ?>
						<?php
						$bs_store_id    = 'bs-store-pay-' . $bs_store_key;
						$bs_store_name  = 'settings[' . $bs_store_key . ']';
						$bs_store_value = $bs_store_method['values'][ $bs_store_key ];
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $bs_store_id ); ?>"><?php echo esc_html( $bs_store_field['label'] ); ?></label></th>
							<td>
								<?php if ( 'switch' === $bs_store_field['type'] ) : ?>
									<?php echo SwitchField::html( $bs_store_id, $bs_store_name, '1' === (string) $bs_store_value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?>
								<?php elseif ( 'textarea' === $bs_store_field['type'] ) : ?>
									<textarea id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_name ); ?>" rows="4" class="large-text"><?php echo esc_textarea( $bs_store_value ); ?></textarea>
								<?php elseif ( 'secret' === $bs_store_field['type'] ) : ?>
									<p><?php echo '' === $bs_store_value ? esc_html__( 'Not set.', 'bs-store' ) : esc_html__( 'Saved.', 'bs-store' ); ?></p>
									<input type="password" id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_name ); ?>" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( '' === $bs_store_value ? __( 'Enter the value', 'bs-store' ) : __( 'Type a new value to replace it', 'bs-store' ) ); ?>">
								<?php elseif ( 'carriers' === $bs_store_field['type'] ) : ?>
									<fieldset id="<?php echo esc_attr( $bs_store_id ); ?>">
										<?php if ( array() === $bs_store_method['carriers'] ) : ?>
											<?php esc_html_e( 'No carriers yet.', 'bs-store' ); ?>
										<?php endif; ?>
										<?php foreach ( $bs_store_method['carriers'] as $bs_store_ref => $bs_store_label ) : ?>
											<label><input type="checkbox" name="<?php echo esc_attr( $bs_store_name ); ?>[]" value="<?php echo esc_attr( (string) $bs_store_ref ); ?>" <?php checked( in_array( (string) $bs_store_ref, explode( ',', $bs_store_value ), true ) ); ?>> <?php echo esc_html( $bs_store_label ); ?></label><br>
										<?php endforeach; ?>
									</fieldset>
								<?php else : ?>
									<input type="<?php echo 'number' === $bs_store_field['type'] ? 'number' : 'text'; ?>" <?php echo 'number' === $bs_store_field['type'] ? 'step="0.01" min="0"' : ''; ?> id="<?php echo esc_attr( $bs_store_id ); ?>" name="<?php echo esc_attr( $bs_store_name ); ?>" value="<?php echo esc_attr( $bs_store_value ); ?>" class="regular-text">
								<?php endif; ?>
								<?php if ( isset( $bs_store_field['help'] ) ) : ?>
									<p class="description"><?php echo esc_html( $bs_store_field['help'] ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					<?php if ( '' !== $bs_store_method['webhook'] ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Notification address', 'bs-store' ); ?></th>
							<td>
								<code><?php echo esc_html( $bs_store_method['webhook'] ); ?></code>
								<p class="description"><?php esc_html_e( 'Enter this address as the webhook in your account with the payment provider. Orders paid online are created when the provider calls it.', 'bs-store' ); ?></p>
							</td>
						</tr>
					<?php endif; ?>
				</table>
			</div>

			<div class="bs-admin-section">
				<h2><?php esc_html_e( 'Where this method may be used', 'bs-store' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Tick nothing in a list to allow everything in it. Tick some to offer the method only for those.', 'bs-store' ); ?></p>
				<?php foreach ( $bs_store_kinds as $bs_store_kind => $bs_store_title ) : ?>
					<fieldset class="bs-store-pay-limits" style="margin:12px 0;">
						<legend><strong><?php echo esc_html( $bs_store_title ); ?></strong></legend>
						<div style="max-height:220px;overflow:auto;border:1px solid #dcdcde;padding:8px;">
							<?php if ( array() === $bs_store_method['options'][ $bs_store_kind ] ) : ?>
								<?php esc_html_e( 'Nothing to choose from yet.', 'bs-store' ); ?>
							<?php endif; ?>
							<?php foreach ( $bs_store_method['options'][ $bs_store_kind ] as $bs_store_value_id => $bs_store_label ) : ?>
								<label style="display:inline-block;min-width:220px;"><input type="checkbox" name="restrictions[<?php echo esc_attr( $bs_store_kind ); ?>][]" value="<?php echo esc_attr( (string) $bs_store_value_id ); ?>" <?php checked( in_array( (int) $bs_store_value_id, $bs_store_method['restrictions'][ $bs_store_kind ], true ) ); ?>> <?php echo esc_html( $bs_store_label ); ?></label>
							<?php endforeach; ?>
						</div>
					</fieldset>
				<?php endforeach; ?>
			</div>
			<?php submit_button( __( 'Save', 'bs-store' ) ); ?>
		</form>
	<?php endif; ?>
</div>
