<?php
/**
 * Template Part: Login Form
 *
 * @package BS_Custom
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );
?>
<div class="bs-af bs-af-log" role="form" aria-label="<?php esc_attr_e( 'Login form', 'ct-custom' ); ?>">
    <div class="bs-af-h df jcsb aic">
        <h3 class="bs-af-t m0"><?php esc_html_e( 'Log In', 'ct-custom' ); ?></h3>
    </div>

    <div class="bs-af-msgs" role="alert" aria-live="polite"></div>

    <div class="bs-af-fs">
        <div class="bs-af-f">
            <label for="ct-login-user" class="bs-af-l fs14"><?php esc_html_e( 'Username or Email', 'ct-custom' ); ?></label>
            <input type="text" id="ct-login-user" class="bs-af-i fs14" name="username_or_email"
                   autocomplete="username" required
                   data-ct-validate-required="true"
                   data-ct-validate-min="1">
        </div>
        <div class="bs-af-f">
            <label for="ct-login-pass" class="bs-af-l fs14"><?php esc_html_e( 'Password', 'ct-custom' ); ?></label>
            <div class="bs-af-pw">
                <input type="password" id="ct-login-pass" class="bs-af-i fs14" name="password"
                       autocomplete="current-password" required
                       data-ct-validate-required="true"
                       data-ct-validate-password="true">
                <button type="button" class="bs-af-pt" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'ct-custom' ); ?>">
                    <svg class="bs-af-eye-s" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg class="bs-af-eye-h" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                </button>
            </div>
            <div class="bs-af-val bs-af-val-h" aria-live="polite">
                <div class="bs-af-r df aic" data-rule="min-length"><?php esc_html_e( 'At least 8 characters', 'ct-custom' ); ?></div>
                <div class="bs-af-r df aic" data-rule="lowercase"><?php esc_html_e( 'One lowercase letter', 'ct-custom' ); ?></div>
                <div class="bs-af-r df aic" data-rule="uppercase"><?php esc_html_e( 'One uppercase letter', 'ct-custom' ); ?></div>
                <div class="bs-af-r df aic" data-rule="digit"><?php esc_html_e( 'One digit', 'ct-custom' ); ?></div>
                <div class="bs-af-r df aic" data-rule="special"><?php esc_html_e( 'One special character', 'ct-custom' ); ?></div>
            </div>
        </div>
        <?php if ( function_exists( 'bs_email_enabled' ) && bs_email_enabled() ) : ?>
            <div class="bs-af-row df jce aic">
                <a href="#" class="bs-af-lk fs14" data-ct-auth-action="show-forgot"><?php esc_html_e( 'Forgot password?', 'ct-custom' ); ?></a>
            </div>
        <?php endif; ?>
    </div>

    <button type="button" class="bs-af-sub df aic jcc w100 cp bs-af-sub-d" data-ct-auth-action="login" disabled>
        <span class="bs-af-sub-t"><?php esc_html_e( 'Log In', 'ct-custom' ); ?></span>
    </button>

</div>
