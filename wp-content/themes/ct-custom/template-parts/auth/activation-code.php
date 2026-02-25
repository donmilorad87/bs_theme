<?php
/**
 * Template Part: Activation Code Form
 *
 * @package BS_Custom
 */

assert( function_exists( 'esc_html__' ), 'esc_html__ must exist' );
assert( function_exists( 'esc_attr__' ), 'esc_attr__ must exist' );
?>
<div class="bs-af bs-af-act" role="form" aria-label="<?php esc_attr_e( 'Account activation form', 'ct-custom' ); ?>">
    <div class="bs-af-h df jcsb aic">
        <h3 class="bs-af-t m0"><?php esc_html_e( 'Activate Account', 'ct-custom' ); ?></h3>
    </div>

    <div class="bs-af-msgs" role="alert" aria-live="polite"></div>

    <p class="bs-af-desc"><?php esc_html_e( 'Enter the 6-digit code sent to your email.', 'ct-custom' ); ?></p>

    <div class="bs-af-fs">
        <input type="hidden" name="email" value="">
        <div class="bs-af-f">
            <label for="ct-activation-code" class="bs-af-l fs14"><?php esc_html_e( 'Activation Code', 'ct-custom' ); ?></label>
            <input type="text" id="ct-activation-code" class="bs-af-i bs-af-code" name="code"
                   inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required
                   data-ct-validate-required="true"
                   data-ct-validate-code="true"
                   placeholder="000000">
        </div>
    </div>

    <button type="button" class="bs-af-sub df aic jcc w100 cp" data-ct-auth-action="verify-activation">
        <span class="bs-af-sub-t"><?php esc_html_e( 'Verify Code', 'ct-custom' ); ?></span>
    </button>

    <div class="bs-af-ft tac fs14">
        <a href="#" class="bs-af-lk fs14" data-ct-auth-action="resend-activation-code"><?php esc_html_e( 'Resend code', 'ct-custom' ); ?></a>
        <span class="bs-af-ft-sep">&middot;</span>
        <a href="#" class="bs-af-lk fs14" data-ct-auth-action="show-login"><?php esc_html_e( 'Back to login', 'ct-custom' ); ?></a>
    </div>
</div>
