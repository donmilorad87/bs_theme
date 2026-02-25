<?php
/**
 * Template Part: Forgot Password Form
 *
 * @package BS_Custom
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );
?>
<div class="bs-af bs-af-fgt" role="form" aria-label="<?php esc_attr_e( 'Reset password form', 'ct-custom' ); ?>">
    <div class="bs-af-h df jcsb aic">
        <h3 class="bs-af-t m0"><?php esc_html_e( 'Reset Password', 'ct-custom' ); ?></h3>
    </div>

    <div class="bs-af-msgs" role="alert" aria-live="polite"></div>

    <div class="bs-af-fs">
        <div class="bs-af-f">
            <label for="ct-forgot-email" class="bs-af-l fs14"><?php esc_html_e( 'Email Address', 'ct-custom' ); ?></label>
            <input type="email" id="ct-forgot-email" class="bs-af-i fs14" name="email"
                   autocomplete="email" required
                   data-ct-validate-required="true"
                   data-ct-validate-email="true">
        </div>
    </div>

    <button type="button" class="bs-af-sub df aic jcc w100 cp bs-af-sub-d" data-ct-auth-action="forgot" disabled>
        <span class="bs-af-sub-t"><?php esc_html_e( 'Send Reset Code', 'ct-custom' ); ?></span>
    </button>

    <div class="bs-af-ft tac fs14">
        <a href="#" class="bs-af-lk fs14" data-ct-auth-action="show-login"><?php esc_html_e( 'Back to login', 'ct-custom' ); ?></a>
    </div>
</div>
