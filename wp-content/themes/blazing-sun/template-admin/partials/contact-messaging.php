<?php
/**
 * Admin Partial: Contact Messaging
 *
 * Sub-tabs for Messages and Configuration (pointers).
 *
 * @package BlazingSun
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use BlazingSun\Cpt\ContactFormCpt;

$forms = ContactFormCpt::get_forms();
if ( ! is_array( $forms ) ) {
	$forms = array();
}

$rest_url                   = esc_url( rest_url( 'blazing-sun-auth/v1' ) );
$bs_user_management_enabled = bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) );
$bs_email_enabled           = bs_normalize_boolean( get_option( 'bs_email_enabled', 'on' ) );
?>
<div class="bs-admin-section bs-contact-admin"
	data-rest-url="<?php echo esc_url( $rest_url ); ?>"
	data-user-management-enabled="<?php echo esc_attr( $bs_user_management_enabled ? '1' : '0' ); ?>"
	data-email-enabled="<?php echo esc_attr( $bs_email_enabled ? '1' : '0' ); ?>">

	<!-- Sub-tab navigation -->
	<div class="bs-contact-tabs">
		<button type="button" class="bs-contact-tabs__btn bs-contact-tabs__btn--active" data-tab="messages">
			<?php esc_html_e( 'Messages', 'blazing-sun' ); ?>
		</button>
		<button type="button" class="bs-contact-tabs__btn" data-tab="config">
			<?php esc_html_e( 'Configuration', 'blazing-sun' ); ?>
		</button>
	</div>

	<!-- Messages sub-tab -->
	<div class="bs-contact-panel bs-contact-panel--active" id="bs_contact_messages_panel">
		<div class="bs-contact-filters">
			<select id="bs_contact_form_filter" class="bs-admin-input bs-admin-input--select">
				<option value=""><?php esc_html_e( 'All Forms', 'blazing-sun' ); ?></option>
				<?php
				$max_opts  = 50;
				$opt_count = 0;
				foreach ( $forms as $form ) :
					if ( $opt_count >= $max_opts ) {
						break;
					}
					++$opt_count;
					?>
					<option value="<?php echo esc_attr( (string) $form['id'] ); ?>"><?php echo esc_html( $form['title'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<select id="bs_contact_status_filter" class="bs-admin-input bs-admin-input--select">
				<option value="all"><?php esc_html_e( 'All', 'blazing-sun' ); ?></option>
				<option value="unread"><?php esc_html_e( 'Unread', 'blazing-sun' ); ?></option>
				<option value="read"><?php esc_html_e( 'Read', 'blazing-sun' ); ?></option>
			</select>
		</div>

		<div id="bs_contact_messages_list" class="bs-contact-messages">
			<p class="bs-admin-no-items"><?php esc_html_e( 'Loading messages...', 'blazing-sun' ); ?></p>
		</div>

		<div id="bs_contact_pagination" class="bs-contact-pagination"></div>
	</div>

	<!-- Configuration sub-tab -->
	<div class="bs-contact-panel" id="bs_contact_config_panel" style="display:none;">
		<h3><?php esc_html_e( 'Contact Forms', 'blazing-sun' ); ?></h3>
		<p class="description">
			<?php esc_html_e( 'Build reusable contact forms with custom fields, conditional logic, file uploads, and captcha. Use the shortcode to place a form in the editor.', 'blazing-sun' ); ?>
		</p>

		<div class="bs-admin-form-builder" id="bs_contact_form_builder" data-forms="<?php echo esc_attr( wp_json_encode( $forms ) ); ?>"
			data-email-enabled="<?php echo esc_attr( $bs_email_enabled ? '1' : '0' ); ?>">
			<div class="bs-admin-form-builder__list">
				<button type="button" class="button button-primary" id="bs_contact_form_add"><?php esc_html_e( 'Add New Form', 'blazing-sun' ); ?></button>
				<div id="bs_contact_form_list" class="bs-admin-form-builder__items"></div>
			</div>
			<div class="bs-admin-form-builder__editor is-hidden" id="bs_contact_form_editor_wrap">
				<form id="bs_contact_form_editor" class="bs-admin-form">
					<?php wp_nonce_field( 'bs_admin_save_contact_form_nonce', 'bs_admin_save_contact_form_nonce' ); ?>
					<input type="hidden" name="form_id" id="bs_contact_form_id" value="">

					<div class="bs-admin-field">
						<label for="bs_contact_form_title"><?php esc_html_e( 'Form Name', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_contact_form_title" name="form_title" placeholder="<?php esc_attr_e( 'Contact Us', 'blazing-sun' ); ?>">
					</div>
					<div class="bs-admin-field" id="bs_contact_form_shortcode_field">
						<label for="bs_contact_form_shortcode"><?php esc_html_e( 'Shortcode', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_contact_form_shortcode" readonly value="">
					</div>

					<div class="bs-admin-field">
						<label for="bs_contact_form_emails"><?php esc_html_e( 'Recipient Emails (comma separated)', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_contact_form_emails" name="form_emails" placeholder="admin@example.com, support@example.com">
					</div>

					<div class="bs-admin-field bs-admin-field--toggle">
						<label><?php esc_html_e( 'Logged-in users only', 'blazing-sun' ); ?></label>
						<label class="bs-seo-toggle">
							<input type="checkbox" id="bs_contact_form_logged_in" class="bs-seo-toggle__input">
							<span class="bs-seo-toggle__slider"></span>
						</label>
					</div>

					<div class="bs-admin-field bs-admin-field--toggle">
						<label><?php esc_html_e( 'Enable Captcha', 'blazing-sun' ); ?></label>
						<label class="bs-seo-toggle">
							<input type="checkbox" id="bs_contact_form_captcha" class="bs-seo-toggle__input">
							<span class="bs-seo-toggle__slider"></span>
						</label>
					</div>

					<div class="bs-admin-field bs-admin-field--toggle">
						<label><?php esc_html_e( 'Enable File Uploads', 'blazing-sun' ); ?></label>
						<label class="bs-seo-toggle">
							<input type="checkbox" id="bs_contact_form_uploads" class="bs-seo-toggle__input">
							<span class="bs-seo-toggle__slider"></span>
						</label>
					</div>

					<div class="bs-admin-field">
						<label for="bs_contact_form_upload_storage"><?php esc_html_e( 'Upload Storage', 'blazing-sun' ); ?></label>
						<select id="bs_contact_form_upload_storage">
							<option value="wordpress"><?php esc_html_e( 'WordPress Media', 'blazing-sun' ); ?></option>
							<option value="s3"><?php esc_html_e( 'AWS S3', 'blazing-sun' ); ?></option>
						</select>
					</div>

					<div class="bs-admin-field">
						<label for="bs_contact_form_s3_bucket"><?php esc_html_e( 'AWS_S3_BUCKET', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_contact_form_s3_bucket" placeholder="bucket.example.com/path/">
					</div>
					<div class="bs-admin-field">
						<label for="bs_contact_form_s3_key"><?php esc_html_e( 'AWS_ACCESS_KEY_ID', 'blazing-sun' ); ?></label>
						<input type="text" id="bs_contact_form_s3_key">
					</div>
					<div class="bs-admin-field">
						<label for="bs_contact_form_s3_secret"><?php esc_html_e( 'AWS_SECRET_ACCESS_KEY', 'blazing-sun' ); ?></label>
						<input type="password" id="bs_contact_form_s3_secret">
					</div>

					<div class="bs-admin-field bs-admin-field--stack">
						<label><?php esc_html_e( 'Fields', 'blazing-sun' ); ?></label>
						<div id="bs_contact_fields_list" class="bs-admin-form-builder__fields"></div>
						<button type="button" class="button" id="bs_contact_field_add"><?php esc_html_e( 'Add Field', 'blazing-sun' ); ?></button>
					</div>

					<div class="bs-admin-form-actions">
						<button type="button" class="button button-primary" id="bs_contact_form_save"><?php esc_html_e( 'Save Form', 'blazing-sun' ); ?></button>
						<button type="button" class="button" id="bs_contact_form_cancel" style="display:none;"><?php esc_html_e( 'Cancel', 'blazing-sun' ); ?></button>
						<button type="button" class="button" id="bs_contact_form_delete"><?php esc_html_e( 'Delete Form', 'blazing-sun' ); ?></button>
					</div>
				</form>
			</div>
		</div>
	</div>

	<?php wp_nonce_field( 'bs_admin_get_contact_messages_count_nonce', 'bs_admin_get_contact_messages_count_nonce' ); ?>

</div>
