<?php
/**
 * General settings admin partial.
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$bs_back_to_top_enabled     = get_theme_mod( 'bs_back_to_top_enabled', true );
$bs_topbar_enabled          = get_theme_mod( 'bs_topbar_enabled', true );
$bs_theme_toggle_enabled    = get_theme_mod( 'bs_theme_toggle_enabled', true );
$bs_languages_enabled       = bs_normalize_boolean( get_theme_mod( 'bs_languages_enabled', true ) );
$bs_blog_enabled            = bs_normalize_boolean( get_theme_mod( 'bs_blog_enabled', true ) );
$bs_user_management_enabled = get_theme_mod( 'bs_user_management_enabled', true );
$bs_email_enabled           = bs_normalize_boolean( get_option( 'bs_email_enabled', 'on' ) );
$bs_search_enabled          = bs_normalize_boolean( get_option( 'bs_search_enabled', '1' ) );
$bs_gdpr_enabled            = \BlazingSun\Gdpr\GdprSettings::enabled();
$bs_contact_throttle_limit  = absint( get_option( 'bs_contact_throttle_limit', 5 ) );
if ( $bs_contact_throttle_limit < 1 ) {
	$bs_contact_throttle_limit = 5;
}
$bs_contact_throttle_window = absint( get_option( 'bs_contact_throttle_window', 1 ) );
if ( $bs_contact_throttle_window < 1 ) {
	$bs_contact_throttle_window = 1;
}
?>

<div class="bs-admin-section bs-general-section"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'bs_admin_save_general_settings_nonce' ) ); ?>"
	data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

	<div class="bs-general-panel bs-general-panel--config">
	<h2><?php esc_html_e( 'Configurations', 'blazing-sun' ); ?></h2>

	<form id="bs_general_form" class="bs-seo-form">
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Top Bar', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_topbar_enabled" class="bs-seo-toggle__input" <?php checked( $bs_topbar_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Dark/Light Toggle', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_theme_toggle_enabled" class="bs-seo-toggle__input" <?php checked( $bs_theme_toggle_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Languages', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_languages_enabled" class="bs-seo-toggle__input" <?php checked( $bs_languages_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Blog', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_blog_enabled" class="bs-seo-toggle__input" <?php checked( $bs_blog_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Back to Top', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_back_to_top_enabled" class="bs-seo-toggle__input" <?php checked( $bs_back_to_top_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Login / Registration', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_user_management_enabled" class="bs-seo-toggle__input" <?php checked( $bs_user_management_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Email', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_email_enabled" class="bs-seo-toggle__input" <?php checked( $bs_email_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable Search', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_search_enabled" class="bs-seo-toggle__input" <?php checked( $bs_search_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field bs-seo-field--toggle">
				<label><?php esc_html_e( 'Enable GDPR', 'blazing-sun' ); ?></label>
				<label class="bs-seo-toggle">
					<input type="checkbox" id="bs_gdpr_enabled" class="bs-seo-toggle__input" <?php checked( $bs_gdpr_enabled ); ?>>
					<span class="bs-seo-toggle__slider"></span>
				</label>
				<p class="bs-seo-field__hint">
					<?php esc_html_e( 'Cookie consent popup, privacy tools on the profile page and the GDPR settings page.', 'blazing-sun' ); ?>
					<?php if ( $bs_gdpr_enabled ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=bs-gdpr' ) ); ?>"><?php esc_html_e( 'GDPR settings', 'blazing-sun' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<div class="bs-general-config">
			<div class="bs-seo-field">
				<label for="bs_contact_throttle_limit"><?php esc_html_e( 'Throttle Limit', 'blazing-sun' ); ?></label>
				<input type="number" id="bs_contact_throttle_limit" class="bs-admin-input" min="1" max="200" value="<?php echo esc_attr( $bs_contact_throttle_limit ); ?>">
				<p class="bs-seo-field__hint"><?php esc_html_e( 'Max submissions per window.', 'blazing-sun' ); ?></p>
			</div>
			<div class="bs-seo-field">
				<label for="bs_contact_throttle_window"><?php esc_html_e( 'Throttle Window (minutes)', 'blazing-sun' ); ?></label>
				<input type="number" id="bs_contact_throttle_window" class="bs-admin-input" min="1" max="1440" value="<?php echo esc_attr( $bs_contact_throttle_window ); ?>">
				<p class="bs-seo-field__hint"><?php esc_html_e( 'Default is 1 minute.', 'blazing-sun' ); ?></p>
			</div>
		</div>
		<span class="bs-seo-form__status" id="bs_general_status"></span>
	</form>
	</div>

</div>
