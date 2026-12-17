<?php
/**
 * Template Part: public privacy request form ([bs_privacy_request], spec §5).
 *
 * The same markup for every visitor (the page may be statically cached);
 * privacy-request.ts posts it to the REST endpoint and shows the result of
 * the email confirmation link (?bs_request=verified|invalid).
 *
 * @package BlazingSun
 */

use BlazingSun\Gdpr\GdprMailer;
use BlazingSun\Gdpr\RequestService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<form class="bs-gr" data-bs-privacy-request novalidate
	data-bs-rest="<?php echo esc_url( rest_url( 'blazing-sun/v1/gdpr/request' ) ); ?>"
	data-bs-verified="<?php esc_attr_e( 'Thank you, your request is confirmed. We have emailed you its reference and the date by which we will answer.', 'blazing-sun' ); ?>"
	data-bs-invalid="<?php esc_attr_e( 'This confirmation link is not valid any more. It works once and for 48 hours; please send your request again.', 'blazing-sun' ); ?>"
	data-bs-fail="<?php esc_attr_e( 'Something went wrong. Please try again.', 'blazing-sun' ); ?>">
	<p class="bs-gr-msg" data-bs-gr-msg role="status" aria-live="polite"></p>
	<p class="bs-fs14">
		<?php esc_html_e( 'Use this form to ask for access to, a copy, correction or deletion of your personal data, or to restrict or object to its use. We will email you a link to confirm the request, and answer within one month.', 'blazing-sun' ); ?>
		<?php if ( is_user_logged_in() ) : ?>
			<?php esc_html_e( 'With an account you can also see, download, correct and delete your data yourself on your profile page.', 'blazing-sun' ); ?>
		<?php endif; ?>
	</p>
	<div class="bs-gr-f">
		<label for="bs-gr-type"><?php esc_html_e( 'What would you like?', 'blazing-sun' ); ?></label>
		<select id="bs-gr-type" name="type" required>
			<?php foreach ( RequestService::TYPES as $bs_gr_type ) : ?>
				<option value="<?php echo esc_attr( $bs_gr_type ); ?>"><?php echo esc_html( GdprMailer::type_label( $bs_gr_type ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="bs-gr-f">
		<label for="bs-gr-email"><?php esc_html_e( 'Email address', 'blazing-sun' ); ?></label>
		<input type="email" id="bs-gr-email" name="email" autocomplete="email" required>
	</div>
	<div class="bs-gr-f">
		<label for="bs-gr-name"><?php esc_html_e( 'Name (optional)', 'blazing-sun' ); ?></label>
		<input type="text" id="bs-gr-name" name="name" autocomplete="name" maxlength="190">
	</div>
	<div class="bs-gr-f">
		<label for="bs-gr-details"><?php esc_html_e( 'Details', 'blazing-sun' ); ?></label>
		<textarea id="bs-gr-details" name="details" rows="5" maxlength="5000"></textarea>
	</div>
	<?php get_template_part( 'template-parts/gdpr/privacy-notice' ); ?>
	<p><button type="submit" class="bs-ck-btn"><?php esc_html_e( 'Send request', 'blazing-sun' ); ?></button></p>
</form>
