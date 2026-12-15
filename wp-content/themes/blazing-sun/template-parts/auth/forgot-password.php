<?php
/**
 * Template Part: Forgot Password Form
 *
 * @package BlazingSun
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );
?>
<div class="bs-af bs-af-fgt" role="form" aria-label="<?php esc_attr_e( 'Reset password form', 'blazing-sun' ); ?>">
	<div class="bs-af-h bs-df bs-jcsb bs-aic">
		<h3 class="bs-af-t bs-m0"><?php esc_html_e( 'Reset Password', 'blazing-sun' ); ?></h3>
	</div>

	<div class="bs-af-msgs" role="alert" aria-live="polite"></div>

	<div class="bs-af-fs">
		<div class="bs-af-f">
			<label for="bs-forgot-email" class="bs-af-l bs-fs14"><?php esc_html_e( 'Email Address', 'blazing-sun' ); ?></label>
			<input type="email" id="bs-forgot-email" class="bs-af-i bs-fs14" name="email"
					autocomplete="email" required
					data-bs-validate-required="true"
					data-bs-validate-email="true">
		</div>
	</div>

	<button type="button" class="bs-af-sub bs-df bs-aic bs-jcc bs-w100 bs-cur-p bs-af-sub-d" data-blazing-sun-auth-action="forgot" disabled>
		<span class="bs-af-sub-t"><?php esc_html_e( 'Send Reset Code', 'blazing-sun' ); ?></span>
	</button>

	<div class="bs-af-ft bs-tac bs-fs14">
		<a href="<?php echo esc_url( bs_get_auth_page_url() ); ?>" class="bs-af-lk bs-fs14" data-blazing-sun-auth-action="show-login"><?php esc_html_e( 'Back to login', 'blazing-sun' ); ?></a>
	</div>
</div>
