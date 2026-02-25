<?php
/**
 * Blog settings admin partial.
 *
 * @package BS_Custom
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$bs_blog_enabled = get_theme_mod( 'bs_blog_enabled', true );
if ( is_string( $bs_blog_enabled ) ) {
    $normalized = strtolower( $bs_blog_enabled );
    $bs_blog_enabled = ! ( '0' === $bs_blog_enabled || 'off' === $normalized || 'false' === $normalized );
}

$bs_blog_comments_disabled = get_theme_mod( 'bs_blog_comments_disabled', false );
if ( is_string( $bs_blog_comments_disabled ) ) {
    $normalized = strtolower( $bs_blog_comments_disabled );
    $bs_blog_comments_disabled = ( '1' === $bs_blog_comments_disabled || 'on' === $normalized || 'true' === $normalized );
}
?>

<div class="ct-blog-section"
     data-nonce="<?php echo esc_attr( wp_create_nonce( 'admin_save_blog_settings_nonce' ) ); ?>"
     data-ajax-url="<?php echo esc_attr( admin_url( 'admin-ajax.php' ) ); ?>">

    <h2><?php esc_html_e( 'Blog', 'ct-custom' ); ?></h2>

    <form id="bs_blog_form" class="ct-seo-form">
        <div class="ct-seo-field ct-seo-field--toggle">
            <label><?php esc_html_e( 'Disable Comments', 'ct-custom' ); ?></label>
            <label class="ct-seo-toggle">
                <input type="checkbox" id="bs_blog_comments_disabled" class="ct-seo-toggle__input" <?php checked( $bs_blog_comments_disabled ); ?>>
                <span class="ct-seo-toggle__slider"></span>
            </label>
        </div>
        <p class="ct-seo-field__hint">
            <?php esc_html_e( 'Closes comment routes and disables comment submissions for posts.', 'ct-custom' ); ?>
        </p>

        <?php if ( ! $bs_blog_enabled ) : ?>
            <p class="ct-seo-field__hint" style="color:#dc2626;">
                <?php esc_html_e( 'Blog is disabled in General settings. Comments are forced off while the blog is disabled.', 'ct-custom' ); ?>
            </p>
        <?php endif; ?>

        <div class="ct-seo-form__actions">
            <button type="button" id="bs_blog_save" class="button button-primary"><?php esc_html_e( 'Save Blog Settings', 'ct-custom' ); ?></button>
            <span class="ct-seo-form__status" id="bs_blog_status"></span>
        </div>
    </form>
</div>
