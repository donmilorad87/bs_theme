<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_user_management_enabled = bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) );
$bs_email_enabled           = bs_normalize_boolean( get_option( 'bs_email_enabled', 'on' ) );
$bs_languages_enabled       = bs_normalize_boolean( get_theme_mod( 'bs_languages_enabled', true ) );
$bs_has_languages           = false;
if ( function_exists( 'bs_get_language_manager' ) ) {
	$bs_lang_mgr = bs_get_language_manager();
	if ( $bs_lang_mgr ) {
		$bs_languages     = $bs_lang_mgr->get_all();
		$bs_has_languages = is_array( $bs_languages ) && count( $bs_languages ) > 0;
	}
}
?>
<div class="wrap bs-admin-page">

	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Blazing Sun Theme Settings', 'blazing-sun' ); ?></h1>
	</div>

	<input type="radio" name="bs_admin_nav" id="bs_rd_general" checked class="bs-admin-nav__radio">
	<input type="radio" name="bs_admin_nav" id="bs_rd_optimization" class="bs-admin-nav__radio">
	<input type="radio" name="bs_admin_nav" id="bs_rd_blog" class="bs-admin-nav__radio">
	<input type="radio" name="bs_admin_nav" id="bs_rd_export_import" class="bs-admin-nav__radio">
	<input type="radio" name="bs_admin_nav" id="bs_rd_contact" class="bs-admin-nav__radio">
	<?php if ( $bs_has_languages ) : ?>
		<input type="radio" name="bs_admin_nav" id="bs_rd_languages" class="bs-admin-nav__radio" <?php disabled( ! $bs_languages_enabled ); ?>>
	<?php endif; ?>
	<input type="radio" name="bs_admin_nav" id="bs_rd_email" class="bs-admin-nav__radio" <?php disabled( ! $bs_email_enabled ); ?>>
	<?php if ( $bs_user_management_enabled ) : ?>
		<input type="radio" name="bs_admin_nav" id="bs_rd_jwt" class="bs-admin-nav__radio">
	<?php endif; ?>
	<input type="radio" name="bs_admin_nav" id="bs_rd_search" class="bs-admin-nav__radio">
	<input type="radio" name="bs_admin_nav" id="bs_rd_seo" class="bs-admin-nav__radio">

	<div class="bs-admin-layout">
		<nav class="bs-admin-nav" aria-label="<?php esc_attr_e( 'Settings sections', 'blazing-sun' ); ?>">
			<label for="bs_rd_general" class="bs-admin-nav__item"><?php esc_html_e( 'General', 'blazing-sun' ); ?></label>
			<label for="bs_rd_optimization" class="bs-admin-nav__item"><?php esc_html_e( 'Optimization', 'blazing-sun' ); ?></label>
			<label for="bs_rd_blog" class="bs-admin-nav__item"><?php esc_html_e( 'Blog', 'blazing-sun' ); ?></label>
			<label for="bs_rd_export_import" class="bs-admin-nav__item"><?php esc_html_e( 'Export / Import', 'blazing-sun' ); ?></label>
			<label for="bs_rd_contact" class="bs-admin-nav__item">
				<?php esc_html_e( 'Contact', 'blazing-sun' ); ?>
				<span class="bs-admin-badge" id="bs_unread_badge" style="display:none;"></span>
			</label>
			<?php if ( $bs_has_languages ) : ?>
				<label for="bs_rd_languages" class="bs-admin-nav__item" <?php echo ! $bs_languages_enabled ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Languages', 'blazing-sun' ); ?></label>
			<?php endif; ?>
			<label for="bs_rd_email" class="bs-admin-nav__item" <?php echo ! $bs_email_enabled ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Email', 'blazing-sun' ); ?></label>
			<?php if ( $bs_user_management_enabled ) : ?>
				<label for="bs_rd_jwt" class="bs-admin-nav__item"><?php esc_html_e( 'JWT Auth', 'blazing-sun' ); ?></label>
			<?php endif; ?>
			<label for="bs_rd_search" class="bs-admin-nav__item"><?php esc_html_e( 'Search', 'blazing-sun' ); ?></label>
			<label for="bs_rd_seo" class="bs-admin-nav__item"><?php esc_html_e( 'SEO', 'blazing-sun' ); ?></label>
		</nav>

		<div class="bs-admin-panels">
			<div class="bs-admin-panel bs-admin-panel--general">
				<?php require_once get_template_directory() . '/template-admin/partials/general-settings.php'; ?>
			</div>
			<div class="bs-admin-panel bs-admin-panel--optimization">
				<?php require_once get_template_directory() . '/template-admin/partials/optimization-settings.php'; ?>
			</div>
			<div class="bs-admin-panel bs-admin-panel--blog">
				<?php require_once get_template_directory() . '/template-admin/partials/blog-settings.php'; ?>
			</div>
			<div class="bs-admin-panel bs-admin-panel--export-import">
				<?php require_once get_template_directory() . '/template-admin/partials/export-import.php'; ?>
			</div>
			<div class="bs-admin-panel bs-admin-panel--contact">
				<?php require_once get_template_directory() . '/template-admin/partials/contact-messaging.php'; ?>
			</div>
			<?php if ( $bs_has_languages ) : ?>
				<div class="bs-admin-panel bs-admin-panel--languages" <?php echo ! $bs_languages_enabled ? 'style="display:none;"' : ''; ?>>
					<?php include_once get_template_directory() . '/template-admin/partials/languages.php'; ?>
				</div>
			<?php endif; ?>
			<div class="bs-admin-panel bs-admin-panel--email" <?php echo ! $bs_email_enabled ? 'style="display:none;"' : ''; ?>>
				<?php require_once get_template_directory() . '/template-admin/partials/email-settings.php'; ?>
			</div>
			<?php if ( $bs_user_management_enabled ) : ?>
				<div class="bs-admin-panel bs-admin-panel--jwt">
					<?php include_once get_template_directory() . '/template-admin/partials/jwt-auth-settings.php'; ?>
				</div>
			<?php endif; ?>
			<div class="bs-admin-panel bs-admin-panel--search">
				<?php require_once get_template_directory() . '/template-admin/partials/search-settings.php'; ?>
			</div>
			<div class="bs-admin-panel bs-admin-panel--seo">
				<?php require_once get_template_directory() . '/template-admin/partials/seo-settings.php'; ?>
			</div>
		</div>
	</div>

</div>
