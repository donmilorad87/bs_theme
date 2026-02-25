<?php
/**
 * General settings admin partial.
 *
 * @package BS_Custom
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$bs_back_to_top_enabled = get_theme_mod( 'bs_back_to_top_enabled', true );
$bs_topbar_enabled      = get_theme_mod( 'bs_topbar_enabled', true );
$bs_theme_toggle_enabled  = get_theme_mod( 'bs_theme_toggle_enabled', true );
$bs_languages_enabled = get_theme_mod( 'bs_languages_enabled', true );
if ( is_string( $bs_languages_enabled ) ) {
    $normalized = strtolower( $bs_languages_enabled );
    $bs_languages_enabled = ! ( '0' === $bs_languages_enabled || 'off' === $normalized || 'false' === $normalized );
}
$bs_blog_enabled = get_theme_mod( 'bs_blog_enabled', true );
if ( is_string( $bs_blog_enabled ) ) {
    $normalized = strtolower( $bs_blog_enabled );
    $bs_blog_enabled = ! ( '0' === $bs_blog_enabled || 'off' === $normalized || 'false' === $normalized );
}
$bs_user_management_enabled = get_theme_mod( 'bs_user_management_enabled', true );
$bs_email_enabled = get_option( 'bs_email_enabled', 'on' );
if ( is_string( $bs_email_enabled ) ) {
    $normalized = strtolower( $bs_email_enabled );
    $bs_email_enabled = ! ( '0' === $bs_email_enabled || 'off' === $normalized || 'false' === $normalized );
}
$bs_contact_throttle_limit = absint( get_option( 'bs_contact_throttle_limit', 5 ) );
if ( $bs_contact_throttle_limit < 1 ) {
    $bs_contact_throttle_limit = 5;
}
$bs_contact_throttle_window = absint( get_option( 'bs_contact_throttle_window', 1 ) );
if ( $bs_contact_throttle_window < 1 ) {
    $bs_contact_throttle_window = 1;
}
?>

<div class="ct-admin-section ct-general-section"
     data-nonce="<?php echo esc_attr( wp_create_nonce( 'admin_save_general_settings_nonce' ) ); ?>"
     data-ajax-url="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>">

    <!-- Radio inputs at wrapper level so ~ combinator reaches panels -->
    <input type="radio" name="bs_general_tab" id="bs_general_tab_config" class="ct-general-tabs__radio" checked>
    <input type="radio" name="bs_general_tab" id="bs_general_tab_optimization" class="ct-general-tabs__radio">

    <div class="ct-general-tabs">
        <label for="bs_general_tab_config" class="ct-general-tabs__label"><?php esc_html_e( 'Configurations', 'ct-custom' ); ?></label>
        <label for="bs_general_tab_optimization" class="ct-general-tabs__label"><?php esc_html_e( 'Optimization', 'ct-custom' ); ?></label>
    </div>

    <div class="ct-general-panel ct-general-panel--config">
    <h2><?php esc_html_e( 'Configurations', 'ct-custom' ); ?></h2>

    <form id="bs_general_form" class="ct-seo-form">
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Top Bar', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_topbar_enabled" class="ct-seo-toggle__input" <?php checked( $bs_topbar_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Dark/Light Toggle', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_theme_toggle_enabled" class="ct-seo-toggle__input" <?php checked( $bs_theme_toggle_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Languages', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_languages_enabled" class="ct-seo-toggle__input" <?php checked( $bs_languages_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Blog', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_blog_enabled" class="ct-seo-toggle__input" <?php checked( $bs_blog_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Back to Top', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_back_to_top_enabled" class="ct-seo-toggle__input" <?php checked( $bs_back_to_top_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Login / Registration', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_user_management_enabled" class="ct-seo-toggle__input" <?php checked( $bs_user_management_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field ct-seo-field--toggle">
                <label><?php esc_html_e( 'Enable Email', 'ct-custom' ); ?></label>
                <label class="ct-seo-toggle">
                    <input type="checkbox" id="bs_email_enabled" class="ct-seo-toggle__input" <?php checked( $bs_email_enabled ); ?>>
                    <span class="ct-seo-toggle__slider"></span>
                </label>
            </div>
        </div>
        <div class="ct-general-config">
            <div class="ct-seo-field">
                <label for="bs_contact_throttle_limit"><?php esc_html_e( 'Throttle Limit', 'ct-custom' ); ?></label>
                <input type="number" id="bs_contact_throttle_limit" class="ct-admin-input" min="1" max="200" value="<?php echo esc_attr( $bs_contact_throttle_limit ); ?>">
                <p class="ct-seo-field__hint"><?php esc_html_e( 'Max submissions per window.', 'ct-custom' ); ?></p>
            </div>
            <div class="ct-seo-field">
                <label for="bs_contact_throttle_window"><?php esc_html_e( 'Throttle Window (minutes)', 'ct-custom' ); ?></label>
                <input type="number" id="bs_contact_throttle_window" class="ct-admin-input" min="1" max="1440" value="<?php echo esc_attr( $bs_contact_throttle_window ); ?>">
                <p class="ct-seo-field__hint"><?php esc_html_e( 'Default is 1 minute.', 'ct-custom' ); ?></p>
            </div>
        </div>
        <span class="ct-seo-form__status" id="bs_general_status"></span>
    </form>
    </div>

    <div class="ct-general-panel ct-general-panel--optimization">
        <?php include_once get_template_directory() . '/template-admin/partials/optimization-settings.php'; ?>
    </div>

</div>
