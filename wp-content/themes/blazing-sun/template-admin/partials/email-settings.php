<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$email_config_raw = get_option( 'bs_email_config', '{}' );
$email_config     = json_decode( $email_config_raw, true );

if ( ! is_array( $email_config ) ) {
	$email_config = array();
}

$ec_host       = isset( $email_config['host'] ) ? $email_config['host'] : '';
$ec_port       = isset( $email_config['port'] ) ? (int) $email_config['port'] : 587;
$ec_username   = isset( $email_config['username'] ) ? $email_config['username'] : '';
$ec_encryption = isset( $email_config['encryption'] ) ? $email_config['encryption'] : 'tls';
$ec_from_email = isset( $email_config['from_email'] ) ? $email_config['from_email'] : '';
$ec_from_name  = isset( $email_config['from_name'] ) ? $email_config['from_name'] : '';

\BlazingSun\Email\EmailTemplateSubscriber::render_tabs( 'config' );
?>
<div class="bs-admin-section">
	<h2><?php esc_html_e( 'SMTP Configuration', 'blazing-sun' ); ?></h2>
	<form id="bs_email_config_form" class="bs-admin-form">
		<?php wp_nonce_field( 'bs_admin_save_email_config_nonce', 'bs_admin_save_email_config_nonce' ); ?>

		<div class="bs-admin-field">
			<label for="bs_ec_host"><?php esc_html_e( 'SMTP Host', 'blazing-sun' ); ?></label>
			<input type="text" name="ec_host" id="bs_ec_host" class="emailConfigInputs"
					value="<?php echo esc_attr( $ec_host ); ?>" placeholder="smtp.example.com" />
		</div>

		<div class="bs-admin-field">
			<label for="bs_ec_port"><?php esc_html_e( 'SMTP Port', 'blazing-sun' ); ?></label>
			<input type="number" name="ec_port" id="bs_ec_port" class="emailConfigInputs"
					value="<?php echo esc_attr( $ec_port ); ?>" min="1" max="65535" />
		</div>

		<div class="bs-admin-field">
			<label for="bs_ec_username"><?php esc_html_e( 'SMTP Username', 'blazing-sun' ); ?></label>
			<input type="text" name="ec_username" id="bs_ec_username" class="emailConfigInputs"
					value="<?php echo esc_attr( $ec_username ); ?>" />
		</div>

		<div class="bs-admin-field">
			<label for="bs_ec_password"><?php esc_html_e( 'SMTP Password', 'blazing-sun' ); ?></label>
			<input type="password" name="ec_password" id="bs_ec_password" class="emailConfigInputs"
					value="" placeholder="<?php esc_attr_e( 'Enter password', 'blazing-sun' ); ?>" />
			<?php if ( ! empty( $email_config['password'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'Password is saved. Leave empty to keep current.', 'blazing-sun' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="bs-admin-field">
			<label for="bs_ec_encryption"><?php esc_html_e( 'Encryption', 'blazing-sun' ); ?></label>
			<select name="ec_encryption" id="bs_ec_encryption" class="emailConfigInputs">
				<option value="tls" <?php selected( $ec_encryption, 'tls' ); ?>><?php esc_html_e( 'TLS', 'blazing-sun' ); ?></option>
				<option value="ssl" <?php selected( $ec_encryption, 'ssl' ); ?>><?php esc_html_e( 'SSL', 'blazing-sun' ); ?></option>
				<option value="none" <?php selected( $ec_encryption, 'none' ); ?>><?php esc_html_e( 'None', 'blazing-sun' ); ?></option>
			</select>
		</div>

		<div class="bs-admin-field">
			<label for="bs_ec_from_email"><?php esc_html_e( 'From Email', 'blazing-sun' ); ?></label>
			<input type="email" name="ec_from_email" id="bs_ec_from_email" class="emailConfigInputs"
					value="<?php echo esc_attr( $ec_from_email ); ?>" />
		</div>

		<div class="bs-admin-field">
			<label for="bs_ec_from_name"><?php esc_html_e( 'From Name', 'blazing-sun' ); ?></label>
			<input type="text" name="ec_from_name" id="bs_ec_from_name" class="emailConfigInputs"
					value="<?php echo esc_attr( $ec_from_name ); ?>" />
		</div>
	</form>
</div>
