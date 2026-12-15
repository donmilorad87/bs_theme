<?php
/**
 * Template Part: Reset Password Form
 *
 * @package BlazingSun
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );
?>
<div class="bs-af bs-af-rp" role="form" aria-label="<?php esc_attr_e( 'Set new password form', 'blazing-sun' ); ?>">
	<div class="bs-af-h bs-df bs-jcsb bs-aic">
		<h3 class="bs-af-t bs-m0"><?php esc_html_e( 'Set New Password', 'blazing-sun' ); ?></h3>
	</div>

	<div class="bs-af-msgs" role="alert" aria-live="polite"></div>

	<div class="bs-af-fs">
		<input type="hidden" name="reset_token" value="">
		<div class="bs-af-f">
			<label for="bs-reset-new-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'New Password', 'blazing-sun' ); ?></label>
			<div class="bs-af-pw">
				<input type="password" id="bs-reset-new-pass" class="bs-af-i bs-fs14" name="new_password"
						autocomplete="new-password" required
						data-bs-validate-required="true"
						data-bs-validate-password="true">
				<button type="button" class="bs-af-pt" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'blazing-sun' ); ?>">
					<svg class="bs-af-eye-s" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
					<svg class="bs-af-eye-h" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
				</button>
			</div>
			<div class="bs-af-val bs-af-val-h" aria-live="polite">
				<div class="bs-af-r bs-df bs-aic" data-rule="min-length"><?php esc_html_e( 'At least 8 characters', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-df bs-aic" data-rule="lowercase"><?php esc_html_e( 'One lowercase letter', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-df bs-aic" data-rule="uppercase"><?php esc_html_e( 'One uppercase letter', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-df bs-aic" data-rule="digit"><?php esc_html_e( 'One digit', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-df bs-aic" data-rule="special"><?php esc_html_e( 'One special character', 'blazing-sun' ); ?></div>
			</div>
		</div>
		<div class="bs-af-f">
			<label for="bs-reset-confirm-pass" class="bs-af-l bs-fs14"><?php esc_html_e( 'Confirm Password', 'blazing-sun' ); ?></label>
			<div class="bs-af-pw">
				<input type="password" id="bs-reset-confirm-pass" class="bs-af-i bs-fs14" name="new_password_confirm"
						autocomplete="new-password" required
						data-bs-validate-required="true"
						data-bs-validate-match="new_password">
				<button type="button" class="bs-af-pt" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'blazing-sun' ); ?>">
					<svg class="bs-af-eye-s" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
					<svg class="bs-af-eye-h" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
				</button>
			</div>
			<div class="bs-af-mh bs-af-mh-h" aria-live="polite">
				<div class="bs-af-r bs-af-mh-pi bs-df bs-aic"><?php esc_html_e( 'Passwords match', 'blazing-sun' ); ?></div>
				<div class="bs-af-r bs-af-mh-fi bs-df bs-aic"><?php esc_html_e( 'Passwords do not match', 'blazing-sun' ); ?></div>
			</div>
		</div>
	</div>

	<button type="button" class="bs-af-sub bs-df bs-aic bs-jcc bs-w100 bs-cur-p bs-af-sub-d" data-blazing-sun-auth-action="reset-password" disabled>
		<span class="bs-af-sub-t"><?php esc_html_e( 'Reset Password', 'blazing-sun' ); ?></span>
	</button>

	<div class="bs-af-ft bs-tac bs-fs14">
		<a href="#" class="bs-af-lk bs-fs14" data-blazing-sun-auth-action="show-login"><?php esc_html_e( 'Back to login', 'blazing-sun' ); ?></a>
	</div>
</div>
