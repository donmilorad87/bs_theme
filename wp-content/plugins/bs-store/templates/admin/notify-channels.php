<?php
/**
 * Notifications → Channels.
 *
 * Expects $bs_store: cards (channel, on, configured, settings, name), notice, admin, templates, log, kinds, gdpr.
 *
 * @package BlazingSun\Store
 */

use BlazingSun\Store\Admin\SwitchField;
use BlazingSun\Store\Admin\Ui\Badge;
use BlazingSun\Store\Admin\Ui\Toolbar;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap bs-admin-page bs-store-notify">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'Channels', 'bs-store' ); ?></h1>
		<div class="bs-admin-header__actions">
			<?php echo Toolbar::button( __( 'Message templates', 'bs-store' ), $bs_store['templates'], 'edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
			<?php echo Toolbar::button( __( 'Message log', 'bs-store' ), $bs_store['log'], 'list-view' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Toolbar. ?>
		</div>
	</div>
	<hr class="wp-header-end">
	<?php if ( null !== $bs_store['notice'] ) : ?>
		<div class="bs-admin-notice bs-admin-notice--<?php echo esc_attr( $bs_store['notice']['type'] ); ?>" role="status"><?php echo esc_html( $bs_store['notice']['text'] ); ?></div>
	<?php endif; ?>

	<div class="bs-admin-section">
		<h2><?php esc_html_e( 'How messages are sent', 'bs-store' ); ?></h2>
		<p><?php esc_html_e( 'A reminder names the kinds it may use in order, for example push, then SMS, then email: the next kind is tried only when the one before could not deliver. With two SMS providers switched on, the first one on this page is used and the second one takes over when it fails. Bloomreach and the webhook receive every event as data; their own campaigns or automations decide what to send.', 'bs-store' ); ?></p>
		<p><?php esc_html_e( 'Consent: emails about their own cart go to customers and to guests who typed their address, always with an unsubscribe link. Text messages go only to numbers whose owner ticked the SMS box at checkout. Push notifications go only to browsers and apps whose owner clicked "Remind me" and allowed notifications.', 'bs-store' ); ?>
			<?php if ( $bs_store['gdpr'] ) : ?>
				<strong><?php esc_html_e( 'GDPR mode is on: guests get emails only after ticking the reminder box.', 'bs-store' ); ?></strong>
			<?php endif; ?>
		</p>
	</div>

	<?php foreach ( $bs_store['cards'] as $bs_store_card ) : ?>
		<?php
		$bs_store_channel = $bs_store_card['channel'];
		$bs_store_id      = 'bs-store-notify-' . $bs_store_channel->id();
		$bs_store_kind    = $bs_store_channel->kind();
		?>
		<div class="bs-admin-section bs-store-notify__card" id="<?php echo esc_attr( $bs_store_id ); ?>">
			<h2>
				<?php echo esc_html( $bs_store_channel->label() ); ?>
				<?php
				if ( $bs_store_card['on'] && ! $bs_store_card['configured'] ) {
					$bs_store_state = Badge::status( __( 'On, but settings are missing', 'bs-store' ), '#f59e0b' );
				} elseif ( $bs_store_card['on'] ) {
					$bs_store_state = Badge::status( __( 'On', 'bs-store' ), '#15803d' );
				} else {
					$bs_store_state = Badge::status( __( 'Off', 'bs-store' ), '#d1d5db' );
				}
				echo Badge::status( $bs_store['kinds'][ $bs_store_kind ] ?? $bs_store_kind, '#dbeafe' ) . ' ' . $bs_store_state; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Badge.
				?>
			</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_store_notify_channel">
				<input type="hidden" name="channel" value="<?php echo esc_attr( $bs_store_channel->id() ); ?>">
				<?php wp_nonce_field( 'bs_store_notify_channel' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $bs_store_id . '-on' ); ?>"><?php esc_html_e( 'Use this channel', 'bs-store' ); ?></label></th>
						<td><?php echo SwitchField::html( $bs_store_id . '-on', 'enabled', $bs_store_card['on'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in SwitchField. ?></td>
					</tr>
					<?php foreach ( $bs_store_channel->fields() as $bs_store_field => $bs_store_spec ) : ?>
						<?php
						$bs_store_input = $bs_store_id . '-' . $bs_store_field;
						$bs_store_type  = (string) ( $bs_store_spec['type'] ?? 'text' );
						$bs_store_value = (string) ( $bs_store_card['settings'][ $bs_store_field ] ?? '' );
						$bs_store_help  = (string) ( $bs_store_spec['help'] ?? '' );
						$bs_store_desc  = '' === $bs_store_help ? '' : $bs_store_input . '-help';
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $bs_store_input ); ?>"><?php echo esc_html( (string) $bs_store_spec['label'] ); ?><?php echo empty( $bs_store_spec['required'] ) ? '' : ' <span aria-hidden="true">*</span>'; ?></label></th>
							<td>
								<?php if ( 'secret' === $bs_store_type ) : ?>
									<?php if ( ! empty( $bs_store_spec['rows'] ) ) : ?>
										<textarea class="large-text code" rows="<?php echo esc_attr( (string) $bs_store_spec['rows'] ); ?>" id="<?php echo esc_attr( $bs_store_input ); ?>" name="settings[<?php echo esc_attr( $bs_store_field ); ?>]" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( '' === $bs_store_value ? '' : __( 'Saved. Paste a new value to replace it.', 'bs-store' ) ); ?>"<?php echo '' === $bs_store_desc ? '' : ' aria-describedby="' . esc_attr( $bs_store_desc ) . '"'; ?>></textarea>
									<?php else : ?>
										<input type="password" class="regular-text" id="<?php echo esc_attr( $bs_store_input ); ?>" name="settings[<?php echo esc_attr( $bs_store_field ); ?>]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' === $bs_store_value ? '' : __( 'Saved. Type a new value to replace it.', 'bs-store' ) ); ?>"<?php echo '' === $bs_store_desc ? '' : ' aria-describedby="' . esc_attr( $bs_store_desc ) . '"'; ?>>
									<?php endif; ?>
									<?php if ( '' !== $bs_store_value ) : ?>
										<span class="bs-store-notify__saved"><?php esc_html_e( 'Saved', 'bs-store' ); ?></span>
									<?php endif; ?>
								<?php elseif ( 'readonly_secret' === $bs_store_type ) : ?>
									<span id="<?php echo esc_attr( $bs_store_input ); ?>"><?php echo esc_html( '' === $bs_store_value ? __( 'Not made yet', 'bs-store' ) : __( 'Saved on this server', 'bs-store' ) ); ?></span>
								<?php elseif ( 'readonly' === $bs_store_type ) : ?>
									<code id="<?php echo esc_attr( $bs_store_input ); ?>" class="bs-store-notify__key"><?php echo esc_html( '' === $bs_store_value ? '—' : $bs_store_value ); ?></code>
								<?php elseif ( 'select' === $bs_store_type ) : ?>
									<select id="<?php echo esc_attr( $bs_store_input ); ?>" name="settings[<?php echo esc_attr( $bs_store_field ); ?>]">
										<?php foreach ( (array) $bs_store_spec['options'] as $bs_store_option => $bs_store_label ) : ?>
											<option value="<?php echo esc_attr( (string) $bs_store_option ); ?>" <?php selected( $bs_store_value, (string) $bs_store_option ); ?>><?php echo esc_html( (string) $bs_store_label ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php elseif ( 'textarea' === $bs_store_type ) : ?>
									<textarea class="large-text code" rows="4" id="<?php echo esc_attr( $bs_store_input ); ?>" name="settings[<?php echo esc_attr( $bs_store_field ); ?>]" spellcheck="false"<?php echo '' === $bs_store_desc ? '' : ' aria-describedby="' . esc_attr( $bs_store_desc ) . '"'; ?>><?php echo esc_textarea( $bs_store_value ); ?></textarea>
								<?php else : ?>
									<input type="<?php echo 'url' === $bs_store_type ? 'url' : 'text'; ?>" class="regular-text" id="<?php echo esc_attr( $bs_store_input ); ?>" name="settings[<?php echo esc_attr( $bs_store_field ); ?>]" value="<?php echo esc_attr( $bs_store_value ); ?>"<?php echo '' === $bs_store_desc ? '' : ' aria-describedby="' . esc_attr( $bs_store_desc ) . '"'; ?>>
								<?php endif; ?>
								<?php if ( '' !== $bs_store_help ) : ?>
									<p class="description" id="<?php echo esc_attr( $bs_store_desc ); ?>"><?php echo esc_html( $bs_store_help ); ?></p>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'bs-store' ); ?></button></p>
			</form>

			<?php if ( 'webpush' === $bs_store_channel->id() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-store-notify__inline">
					<input type="hidden" name="action" value="bs_store_notify_vapid">
					<?php wp_nonce_field( 'bs_store_notify_vapid' ); ?>
					<button type="submit" class="button"<?php echo '' === $bs_store_card['settings']['public_key'] ? '' : ' data-bs-store-confirm="' . esc_attr__( 'New keys end every browser subscription. Continue?', 'bs-store' ) . '"'; ?>><?php echo esc_html( '' === $bs_store_card['settings']['public_key'] ? __( 'Make keys', 'bs-store' ) : __( 'Make new keys', 'bs-store' ) ); ?></button>
				</form>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bs-store-notify__test">
				<input type="hidden" name="action" value="bs_store_notify_test">
				<input type="hidden" name="channel" value="<?php echo esc_attr( $bs_store_channel->id() ); ?>">
				<?php wp_nonce_field( 'bs_store_notify_test' ); ?>
				<?php if ( 'sms' === $bs_store_kind ) : ?>
					<label for="<?php echo esc_attr( $bs_store_id . '-test' ); ?>"><?php esc_html_e( 'Send a test to', 'bs-store' ); ?></label>
					<input type="tel" id="<?php echo esc_attr( $bs_store_id . '-test' ); ?>" name="phone" placeholder="+381641234567" required>
				<?php elseif ( 'push' === $bs_store_kind ) : ?>
					<span class="description"><?php esc_html_e( 'The test goes to the browsers and apps subscribed by your own customer account.', 'bs-store' ); ?></span>
				<?php else : ?>
					<label for="<?php echo esc_attr( $bs_store_id . '-test' ); ?>"><?php esc_html_e( 'Send a test to', 'bs-store' ); ?></label>
					<input type="email" id="<?php echo esc_attr( $bs_store_id . '-test' ); ?>" name="email" value="<?php echo esc_attr( $bs_store['admin'] ); ?>" required>
				<?php endif; ?>
				<button type="submit" class="button"<?php disabled( ! $bs_store_card['configured'] ); ?>><?php esc_html_e( 'Send test', 'bs-store' ); ?></button>
			</form>
		</div>
	<?php endforeach; ?>
</div>
