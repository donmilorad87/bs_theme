<?php
/**
 * Blog settings admin partial.
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_blog_enabled           = bs_normalize_boolean( get_theme_mod( 'bs_blog_enabled', true ) );
$bs_blog_comments_disabled = bs_normalize_boolean( get_theme_mod( 'bs_blog_comments_disabled', false ), false );
?>

<div class="bs-blog-section"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_admin_save_blog_settings_nonce' ) ); ?>"
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

	<h2><?php esc_html_e( 'Blog', 'blazing-sun' ); ?></h2>

	<form id="bs_blog_form" class="bs-seo-form">
		<div class="bs-seo-field bs-seo-field--toggle">
			<label><?php esc_html_e( 'Disable Comments', 'blazing-sun' ); ?></label>
			<label class="bs-seo-toggle">
				<input type="checkbox" id="bs_blog_comments_disabled" class="bs-seo-toggle__input" <?php checked( $bs_blog_comments_disabled ); ?>>
				<span class="bs-seo-toggle__slider"></span>
			</label>
		</div>
		<p class="bs-seo-field__hint">
			<?php esc_html_e( 'Closes comment routes and disables comment submissions for posts.', 'blazing-sun' ); ?>
		</p>

		<?php if ( ! $bs_blog_enabled ) : ?>
			<p class="bs-seo-field__hint" style="color:#dc2626;">
				<?php esc_html_e( 'Blog is disabled in General settings. Comments are forced off while the blog is disabled.', 'blazing-sun' ); ?>
			</p>
		<?php endif; ?>

		<div class="bs-seo-form__actions">
			<button type="button" id="bs_blog_save" class="button button-primary"><?php esc_html_e( 'Save Blog Settings', 'blazing-sun' ); ?></button>
			<span class="bs-seo-form__status" id="bs_blog_status"></span>
		</div>
	</form>
</div>
