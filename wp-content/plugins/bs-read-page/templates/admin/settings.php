<?php
/**
 * Blazing Sun Theme → Add-ons → BS Read Page.
 *
 * Expects $bs_read_page: settings (Settings::get()), key_external.
 *
 * @package BlazingSun\ReadPage
 */

use BlazingSun\ReadPage\Controller\SettingsController;
use BlazingSun\ReadPage\Service\Settings;

defined( 'ABSPATH' ) || exit;

$bs_read_page_settings = $bs_read_page['settings'];
$bs_read_page_name     = static fn( string $field ): string => Settings::OPTION . '[' . $field . ']';
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS Read Page', 'bs-read-page' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>

	<form method="post" action="options.php">
		<?php settings_fields( SettingsController::GROUP ); ?>

		<div class="bs-admin-section">
		<h2><?php esc_html_e( 'How pages are read', 'bs-read-page' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Engine', 'bs-read-page' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Engine', 'bs-read-page' ); ?></legend>
						<label>
							<input type="radio" name="<?php echo esc_attr( $bs_read_page_name( 'engine' ) ); ?>" value="<?php echo esc_attr( Settings::ENGINE_OPENAI ); ?>" <?php checked( $bs_read_page_settings['engine'], Settings::ENGINE_OPENAI ); ?>>
							<?php esc_html_e( 'OpenAI — creates an MP3 file per page (paid, same voice for every visitor)', 'bs-read-page' ); ?>
						</label><br>
						<label>
							<input type="radio" name="<?php echo esc_attr( $bs_read_page_name( 'engine' ) ); ?>" value="<?php echo esc_attr( Settings::ENGINE_BROWSER ); ?>" <?php checked( $bs_read_page_settings['engine'], Settings::ENGINE_BROWSER ); ?>>
							<?php esc_html_e( 'Browser voice — the visitor\'s browser reads the text (free, no file; the voice depends on the visitor\'s device)', 'bs-read-page' ); ?>
						</label>
					</fieldset>
				</td>
			</tr>
		</table>
		</div>

		<div class="bs-admin-section" data-bs-read-page-engine="openai">
		<h2><?php esc_html_e( 'OpenAI', 'bs-read-page' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="bs-read-page-key"><?php esc_html_e( 'API key (OPENAI_API_KEY)', 'bs-read-page' ); ?></label></th>
				<td>
					<?php if ( $bs_read_page['key_external'] ) : ?>
						<p><?php esc_html_e( 'The key is set in wp-config.php (BS_OPENAI_API_KEY) or the OPENAI_API_KEY environment variable. That one is used.', 'bs-read-page' ); ?></p>
					<?php else : ?>
						<input type="password" id="bs-read-page-key" class="regular-text" autocomplete="off" spellcheck="false"
							name="<?php echo esc_attr( $bs_read_page_name( 'api_key' ) ); ?>" value=""
							placeholder="<?php echo '' === $bs_read_page_settings['api_key'] ? 'sk-…' : esc_attr__( 'A key is saved. Type a new one to replace it.', 'bs-read-page' ); ?>">
						<?php if ( '' !== $bs_read_page_settings['api_key'] ) : ?>
							<p>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( $bs_read_page_name( 'remove_api_key' ) ); ?>" value="1">
									<?php esc_html_e( 'Remove the saved key', 'bs-read-page' ); ?>
								</label>
							</p>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'The saved key is never shown again. It is stored in the database; defining BS_OPENAI_API_KEY in wp-config.php keeps it out of the database.', 'bs-read-page' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-read-page-openai-voice"><?php esc_html_e( 'Voice', 'bs-read-page' ); ?></label></th>
				<td>
					<select id="bs-read-page-openai-voice" name="<?php echo esc_attr( $bs_read_page_name( 'openai_voice' ) ); ?>">
						<?php foreach ( Settings::OPENAI_VOICES as $bs_read_page_voice ) : ?>
							<option value="<?php echo esc_attr( $bs_read_page_voice ); ?>" <?php selected( $bs_read_page_settings['openai_voice'], $bs_read_page_voice ); ?>><?php echo esc_html( ucfirst( $bs_read_page_voice ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Voice samples are in OpenAI\'s "Text to speech" guide. Use the instructions below for the character: male or female sound, tone, colour.', 'bs-read-page' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-read-page-instructions"><?php esc_html_e( 'Reading instructions', 'bs-read-page' ); ?></label></th>
				<td>
					<textarea id="bs-read-page-instructions" class="large-text" rows="5" maxlength="4096"
						name="<?php echo esc_attr( $bs_read_page_name( 'openai_instructions' ) ); ?>"
						placeholder="<?php esc_attr_e( 'e.g. Read like a calm, warm radio host. Slow pace, clear pronunciation, a short pause after each heading.', 'bs-read-page' ); ?>"><?php echo esc_textarea( $bs_read_page_settings['openai_instructions'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Tell the AI how to read: tone, emotion, pace, accent, character. Used for audio created from now on; create a page\'s audio again to apply it there.', 'bs-read-page' ); ?></p>
				</td>
			</tr>
		</table>
		</div>

		<div class="bs-admin-section" data-bs-read-page-engine="browser">
		<h2><?php esc_html_e( 'Browser voice', 'bs-read-page' ); ?></h2>
		<table class="form-table" role="presentation" data-bs-read-page-voice-picker
			data-sample="<?php esc_attr_e( 'This is how the page will sound.', 'bs-read-page' ); ?>"
			data-default-label="<?php esc_attr_e( 'Browser default for the page language', 'bs-read-page' ); ?>"
			data-missing-label="<?php esc_attr_e( '(not on this device)', 'bs-read-page' ); ?>">
			<tr>
				<th scope="row"><label for="bs-read-page-browser-voice"><?php esc_html_e( 'Voice', 'bs-read-page' ); ?></label></th>
				<td>
					<select id="bs-read-page-browser-voice" name="<?php echo esc_attr( $bs_read_page_name( 'browser_voice' ) ); ?>" data-selected="<?php echo esc_attr( $bs_read_page_settings['browser_voice'] ); ?>">
						<option value=""><?php esc_html_e( 'Browser default for the page language', 'bs-read-page' ); ?></option>
					</select>
					<button type="button" class="button" data-bs-read-page-test><?php esc_html_e( 'Test voice', 'bs-read-page' ); ?></button>
					<p class="description"><?php esc_html_e( 'The list shows the voices of the browser you are using now. A visitor whose device does not have the chosen voice hears their browser\'s default voice.', 'bs-read-page' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-read-page-rate"><?php esc_html_e( 'Speed', 'bs-read-page' ); ?></label></th>
				<td><input type="number" id="bs-read-page-rate" class="small-text" min="0.5" max="2" step="0.1" name="<?php echo esc_attr( $bs_read_page_name( 'browser_rate' ) ); ?>" value="<?php echo esc_attr( (string) $bs_read_page_settings['browser_rate'] ); ?>"> <span class="description"><?php esc_html_e( '0.5 – 2, normal is 1', 'bs-read-page' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-read-page-pitch"><?php esc_html_e( 'Pitch', 'bs-read-page' ); ?></label></th>
				<td><input type="number" id="bs-read-page-pitch" class="small-text" min="0" max="2" step="0.1" name="<?php echo esc_attr( $bs_read_page_name( 'browser_pitch' ) ); ?>" value="<?php echo esc_attr( (string) $bs_read_page_settings['browser_pitch'] ); ?>"> <span class="description"><?php esc_html_e( '0 – 2, normal is 1 (lower sounds deeper)', 'bs-read-page' ); ?></span></td>
			</tr>
		</table>
		</div>

		<?php submit_button(); ?>
	</form>
</div>
