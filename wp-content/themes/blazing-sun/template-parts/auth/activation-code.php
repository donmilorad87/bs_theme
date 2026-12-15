<?php
/**
 * Template Part: Activation Code Form
 *
 * @package BlazingSun
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );
?>
<div class="bs-af bs-af-act" role="form" aria-label="<?php esc_attr_e( 'Account activation form', 'blazing-sun' ); ?>">
	<div class="bs-af-h bs-df bs-jcsb bs-aic">
		<h3 class="bs-af-t bs-m0"><?php esc_html_e( 'Activate Account', 'blazing-sun' ); ?></h3>
	</div>

	<div class="bs-af-msgs" role="alert" aria-live="polite"></div>

	<p class="bs-af-desc"><?php esc_html_e( 'Enter the 6-digit code sent to your email.', 'blazing-sun' ); ?></p>

	<div class="bs-af-fs">
		<input type="hidden" name="email" value="">
		<div class="bs-af-f">
			<label for="bs-activation-code" class="bs-af-l bs-fs14"><?php esc_html_e( 'Activation Code', 'blazing-sun' ); ?></label>
			<input type="text" id="bs-activation-code" class="bs-af-i bs-af-code" name="code"
					inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required
					data-bs-validate-required="true"
					data-bs-validate-code="true"
					placeholder="000000">
		</div>
	</div>

	<button type="button" class="bs-af-sub bs-df bs-aic bs-jcc bs-w100 bs-cur-p" data-blazing-sun-auth-action="verify-activation">
		<span class="bs-af-sub-t"><?php esc_html_e( 'Verify Code', 'blazing-sun' ); ?></span>
	</button>

	<div class="bs-af-ft bs-tac bs-fs14">
		<a href="#" class="bs-af-lk bs-fs14" data-blazing-sun-auth-action="resend-activation-code"><?php esc_html_e( 'Resend code', 'blazing-sun' ); ?></a>
		<span class="bs-af-ft-sep">&middot;</span>
		<a href="#" class="bs-af-lk bs-fs14" data-blazing-sun-auth-action="show-login"><?php esc_html_e( 'Back to login', 'blazing-sun' ); ?></a>
	</div>
</div>
