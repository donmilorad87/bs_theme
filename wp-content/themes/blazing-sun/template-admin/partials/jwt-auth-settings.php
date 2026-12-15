<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$jwt_raw = get_option( 'bs_jwt_auth', '{}' );
$jwt     = json_decode( $jwt_raw, true );

if ( ! is_array( $jwt ) ) {
	$jwt = array();
}

$jwt_secret           = isset( $jwt['secret'] ) ? $jwt['secret'] : '';
$jwt_expiration_hours = isset( $jwt['expiration_hours'] ) ? (int) $jwt['expiration_hours'] : 24;

$bs_user_management_enabled = bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) );

?>
<div class="bs-admin-section">
	<h2><?php esc_html_e( 'JWT Authentication', 'blazing-sun' ); ?></h2>
	<form id="bs_jwt_auth_form" class="bs-admin-form" data-user-management-enabled="<?php echo esc_attr( $bs_user_management_enabled ? '1' : '0' ); ?>">
		<?php wp_nonce_field( 'bs_admin_save_jwt_auth_nonce', 'bs_admin_save_jwt_auth_nonce' ); ?>
		<?php if ( ! $bs_user_management_enabled ) : ?>
			<p class="bs-admin-hint"><?php esc_html_e( 'Enable Login / Registration to use JWT auth.', 'blazing-sun' ); ?></p>
		<?php endif; ?>

		<div class="bs-admin-field">
			<label for="bs_jwt_secret"><?php esc_html_e( 'JWT Secret', 'blazing-sun' ); ?></label>
			<input type="password" name="jwt_secret" id="bs_jwt_secret" class="jwtAuthInputs"
					value="<?php echo esc_attr( $jwt_secret ); ?>" <?php disabled( ! $bs_user_management_enabled ); ?>/>
			<button type="button" id="bs_generate_jwt_secret_btn" class="button" <?php disabled( ! $bs_user_management_enabled ); ?>><?php esc_html_e( 'Generate Secret', 'blazing-sun' ); ?></button>
		</div>

		<div class="bs-admin-field">
			<label for="bs_jwt_expiration_hours"><?php esc_html_e( 'Expiration (hours)', 'blazing-sun' ); ?></label>
			<input type="number" name="jwt_expiration_hours" id="bs_jwt_expiration_hours" class="jwtAuthInputs"
					value="<?php echo esc_attr( $jwt_expiration_hours ); ?>" min="1" max="8760" <?php disabled( ! $bs_user_management_enabled ); ?>/>
		</div>
	</form>
</div>
