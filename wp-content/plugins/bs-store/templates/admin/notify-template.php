<?php
/**
 * Notifications → Message templates: one template's editor and preview.
 *
 * Expects $bs_store: key, template (Templates::get()), preview (email, sms, sms_info, push_title, push_body), notice, back.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\Ui\Toolbar;

defined( 'ABSPATH' ) || exit;

$bs_store_t    = $bs_store['template'];
$bs_store_info = $bs_store['preview']['sms_info'];
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1><?php echo esc_html( (string) $bs_store_t['label'] ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'All messages', 'bs-store' ), $bs_store['back'], 'arrow-left-alt2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-store-notify__editor">
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-admin-section">
			<input type="hidden" name="action" value="bs_store_notify_template">
			<input type="hidden" name="template" value="<?php echo esc_attr( $bs_store['key'] ); ?>">
			<?php wp_nonce_field( 'bs_store_notify_template' ); ?>
			<h2><?php esc_html_e( 'Texts', 'bs-store' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Placeholders are replaced in every message:', 'bs-store' ); ?></p>
			<ul class="bs-store-notify__placeholders">
				<?php foreach ( (array) ( $bs_store_t['placeholders'] ?? array() ) as $bs_store_name => $bs_store_desc ) : ?>
					<li><code>{<?php echo esc_html( (string) $bs_store_name ); ?>}</code> <?php echo esc_html( (string) $bs_store_desc ); ?></li>
				<?php endforeach; ?>
			</ul>

			<h3><?php esc_html_e( 'Email', 'bs-store' ); ?></h3>
			<p>
				<label for="bs-store-tpl-subject"><?php esc_html_e( 'Subject', 'bs-store' ); ?></label><br>
				<input type="text" class="large-text" id="bs-store-tpl-subject" name="subject" value="<?php echo esc_attr( (string) $bs_store_t['subject'] ); ?>">
			</p>
			<p>
				<label for="bs-store-tpl-html"><?php esc_html_e( 'Text (HTML)', 'bs-store' ); ?></label><br>
				<textarea class="large-text code" rows="10" id="bs-store-tpl-html" name="html" aria-describedby="bs-store-tpl-html-help"><?php echo esc_textarea( (string) $bs_store_t['html'] ); ?></textarea>
				<span class="description" id="bs-store-tpl-html-help"><?php esc_html_e( 'Paragraphs, links and simple formatting. The shop name, layout and the unsubscribe link are added around it.', 'bs-store' ); ?></span>
			</p>

			<h3><?php esc_html_e( 'SMS', 'bs-store' ); ?></h3>
			<p>
				<label for="bs-store-tpl-sms"><?php esc_html_e( 'Text message', 'bs-store' ); ?></label><br>
				<textarea class="large-text" rows="3" id="bs-store-tpl-sms" name="sms" data-bs-store-sms aria-describedby="bs-store-tpl-sms-count"><?php echo esc_textarea( (string) $bs_store_t['sms'] ); ?></textarea>
				<?php
				/* translators: 1: characters, 2: number of SMS, 3: characters per SMS. */
				$bs_store_gsm = __( 'GSM-7: %1$d characters, %2$d SMS (%3$d per SMS)', 'bs-store' );
				/* translators: 1: characters, 2: number of SMS, 3: characters per SMS. */
				$bs_store_ucs = __( 'Unicode (č, ć, š, ž, đ, Cyrillic or emoji): %1$d characters, %2$d SMS (%3$d per SMS)', 'bs-store' );
				?>
				<output id="bs-store-tpl-sms-count" class="description" for="bs-store-tpl-sms" data-bs-store-sms-count data-gsm="<?php echo esc_attr( $bs_store_gsm ); ?>" data-ucs="<?php echo esc_attr( $bs_store_ucs ); ?>"></output>
				<span class="description"><?php esc_html_e( 'Counted as typed; placeholders change the real length. One letter such as č switches the whole message to Unicode, where an SMS holds 70 characters instead of 160.', 'bs-store' ); ?></span>
			</p>

			<h3><?php esc_html_e( 'Push notification', 'bs-store' ); ?></h3>
			<p>
				<label for="bs-store-tpl-push-title"><?php esc_html_e( 'Title', 'bs-store' ); ?></label><br>
				<input type="text" class="large-text" maxlength="128" id="bs-store-tpl-push-title" name="push_title" value="<?php echo esc_attr( (string) $bs_store_t['push_title'] ); ?>">
			</p>
			<p>
				<label for="bs-store-tpl-push-body"><?php esc_html_e( 'Text', 'bs-store' ); ?></label><br>
				<input type="text" class="large-text" maxlength="255" id="bs-store-tpl-push-body" name="push_body" value="<?php echo esc_attr( (string) $bs_store_t['push_body'] ); ?>">
			</p>
			<p class="bs-store-notify__actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button>
				<?php if ( $bs_store_t['custom'] ) : ?>
					<button type="submit" class="button" name="reset" value="1" data-bs-store-confirm="<?php esc_attr_e( 'Throw away your changes and use the default texts?', 'bs-store' ); ?>"><?php esc_html_e( 'Back to default texts', 'bs-store' ); ?></button>
				<?php endif; ?>
			</p>
		</form>

		<div class="bs-admin-section bs-store-notify__preview">
			<h2><?php esc_html_e( 'Preview', 'bs-store' ); ?></h2>
			<p class="description"><?php esc_html_e( 'With sample values, as last saved.', 'bs-store' ); ?></p>
			<h3><?php esc_html_e( 'Email', 'bs-store' ); ?></h3>
			<iframe class="bs-store-notify__mail" title="<?php esc_attr_e( 'Email preview', 'bs-store' ); ?>" sandbox="" srcdoc="<?php echo esc_attr( $bs_store['preview']['email'] ); ?>"></iframe>
			<h3><?php esc_html_e( 'SMS', 'bs-store' ); ?></h3>
			<div class="bs-store-notify__bubble"><?php echo nl2br( esc_html( $bs_store['preview']['sms'] ) ); ?></div>
			<p class="description">
				<?php
				/* translators: 1: GSM-7 or UCS-2, 2: characters, 3: number of SMS. */
				echo esc_html( sprintf( __( '%1$s, %2$d characters, %3$d SMS.', 'bs-store' ), $bs_store_info['encoding'], $bs_store_info['units'], $bs_store_info['segments'] ) );
				?>
			</p>
			<h3><?php esc_html_e( 'Push notification', 'bs-store' ); ?></h3>
			<div class="bs-store-notify__push">
				<strong><?php echo esc_html( $bs_store['preview']['push_title'] ); ?></strong>
				<span><?php echo esc_html( $bs_store['preview']['push_body'] ); ?></span>
			</div>
		</div>
	</div>
</div>
