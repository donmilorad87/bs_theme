<?php
/**
 * Security admin partial: hidden login address.
 * Plain form posting to admin-post.php (no JS bundle).
 *
 * @package BlazingSun
 */

use BlazingSun\Security\Admin\SecurityAdminController;
use BlazingSun\Security\LoginGate;
use BlazingSun\Security\LoginGateSubscriber;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_security_slug     = (string) get_option( LoginGate::OPTION_SLUG, '' );
$bs_security_enabled  = '1' === (string) get_option( LoginGate::OPTION_ENABLED, '' );
$bs_security_switched = defined( 'BS_DISABLE_LOGIN_GATE' ) && BS_DISABLE_LOGIN_GATE;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only result code set by the redirect after saving; only looked up in the list below.
$bs_security_code     = isset( $_GET['bs_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_notice'] ) ) : '';
$bs_security_messages = array(
	'on'      => __( 'Hidden login is on. Save the secret address now: it is the only way to the login form.', 'blazing-sun' ),
	'saved'   => __( 'Address saved. Hidden login is off.', 'blazing-sun' ),
	'off'     => __( 'Hidden login is off.', 'blazing-sun' ),
	'invalid' => __( 'Not saved. The address needs 8 to 64 characters (letters, numbers, "-" and "_"), must not start with "wp-" and must not be an obvious word.', 'blazing-sun' ),
	'taken'   => __( 'Not saved. A page or post already uses this address.', 'blazing-sun' ),
);

if ( isset( $bs_security_messages[ $bs_security_code ] ) ) {
	$bs_security_class = in_array( $bs_security_code, array( 'invalid', 'taken' ), true ) ? 'notice-error' : 'notice-success';
	echo '<div class="notice ' . esc_attr( $bs_security_class ) . '" role="status"><p>' . esc_html( $bs_security_messages[ $bs_security_code ] ) . '</p></div>';
}
if ( $bs_security_switched ) {
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Hidden login is switched off by BS_DISABLE_LOGIN_GATE in wp-config.php.', 'blazing-sun' ) . '</p></div>';
}
?>

<section class="bs-admin-section bs-security">
	<h2><?php esc_html_e( 'Hidden login', 'blazing-sun' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'When this is on, wp-login.php and /wp-admin/ answer "page not found" for everybody who is not signed in. Opening the secret address below unlocks the login form in that browser for 12 hours. Signing in over XML-RPC is switched off as well.', 'blazing-sun' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( SecurityAdminController::ACTION ); ?>">
		<?php wp_nonce_field( SecurityAdminController::ACTION ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'blazing-sun' ); ?></th>
				<td>
					<label for="bs_login_gate_enabled">
						<input type="checkbox" id="bs_login_gate_enabled" name="bs_login_gate_enabled" value="1" <?php checked( $bs_security_enabled ); ?>>
						<?php esc_html_e( 'Hide wp-login.php and /wp-admin/', 'blazing-sun' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs_login_gate_slug"><?php esc_html_e( 'Secret address', 'blazing-sun' ); ?></label></th>
				<td>
					<code><?php echo esc_html( home_url( '/' ) ); ?></code>
					<input type="text" id="bs_login_gate_slug" name="bs_login_gate_slug" class="regular-text code" autocomplete="off" spellcheck="false" minlength="8" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{7,63}" value="<?php echo esc_attr( $bs_security_slug ); ?>" aria-describedby="bs_login_gate_slug_help">
					<p class="description" id="bs_login_gate_slug_help">
						<?php esc_html_e( '8 to 64 characters: letters, numbers, "-" and "_". Longer and random is safer. Do not link to it anywhere.', 'blazing-sun' ); ?>
					</p>
				</td>
			</tr>
			<?php if ( '' !== LoginGateSubscriber::active_slug() ) : ?>
				<tr>
					<th scope="row"><label for="bs_login_gate_url"><?php esc_html_e( 'Sign in here', 'blazing-sun' ); ?></label></th>
					<td>
						<input type="text" id="bs_login_gate_url" class="large-text code" readonly value="<?php echo esc_attr( home_url( '/' . $bs_security_slug . '/' ) ); ?>">
						<p class="description"><?php esc_html_e( 'Keep this address somewhere safe, for example in a password manager.', 'blazing-sun' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
		</table>

		<p>
			<button type="submit" name="operation" value="save" class="button button-primary"><?php esc_html_e( 'Save', 'blazing-sun' ); ?></button>
			<button type="submit" name="operation" value="generate" class="button" formnovalidate><?php esc_html_e( 'Make a random address and save', 'blazing-sun' ); ?></button>
		</p>
	</form>

	<h3><?php esc_html_e( 'If you lose the address', 'blazing-sun' ); ?></h3>
	<p class="description">
		<?php esc_html_e( 'Add this line to wp-config.php to switch hidden login off, sign in, then set a new address:', 'blazing-sun' ); ?>
		<code>define( 'BS_DISABLE_LOGIN_GATE', true );</code>
	</p>
</section>
