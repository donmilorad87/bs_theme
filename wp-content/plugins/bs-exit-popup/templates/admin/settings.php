<?php
/**
 * BS Exit Popup page, Settings tab (required by page.php).
 *
 * Expects $bs_exit_popup: settings (Settings::get()), post_types (WP_Post_Type[]), popups (published WP_Post[]).
 *
 * @package BlazingSun\ExitPopup
 */

use BlazingSun\ExitPopup\Controller\SettingsController;
use BlazingSun\ExitPopup\Service\Settings;

defined( 'ABSPATH' ) || exit;

$bs_exit_popup_settings = $bs_exit_popup['settings'];
$bs_exit_popup_name     = static fn( string $field ): string => Settings::OPTION . '[' . $field . ']';
?>
<form method="post" action="options.php">
	<?php settings_fields( SettingsController::GROUP ); ?>

	<div class="bs-admin-section">
	<h2><?php esc_html_e( 'Which popup', 'bs-exit-popup' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="bs-exit-popup-default"><?php esc_html_e( 'Default popup', 'bs-exit-popup' ); ?></label></th>
			<td>
				<select id="bs-exit-popup-default" name="<?php echo esc_attr( $bs_exit_popup_name( 'default_popup' ) ); ?>">
					<option value="0"><?php esc_html_e( '— none —', 'bs-exit-popup' ); ?></option>
					<?php foreach ( $bs_exit_popup['popups'] as $bs_exit_popup_post ) : ?>
						<option value="<?php echo esc_attr( (string) $bs_exit_popup_post->ID ); ?>" <?php selected( $bs_exit_popup_settings['default_popup'], (int) $bs_exit_popup_post->ID ); ?>><?php echo esc_html( get_the_title( $bs_exit_popup_post ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Shown on every page that has not chosen another popup, or none, in its "BS Exit Popup" box on the edit screen. With "none", only pages that choose a popup show one.', 'bs-exit-popup' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Content types', 'bs-exit-popup' ); ?></th>
			<td>
				<fieldset>
					<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'bs-exit-popup' ); ?></legend>
					<?php // Empty value: the list is submitted even when nothing is ticked. ?>
					<input type="hidden" name="<?php echo esc_attr( $bs_exit_popup_name( 'post_types' ) ); ?>[]" value="">
					<?php foreach ( $bs_exit_popup['post_types'] as $bs_exit_popup_type ) : ?>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $bs_exit_popup_name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $bs_exit_popup_type->name ); ?>" <?php checked( in_array( $bs_exit_popup_type->name, $bs_exit_popup_settings['post_types'], true ) ); ?>>
							<?php echo esc_html( $bs_exit_popup_type->labels->name ); ?>
						</label><br>
					<?php endforeach; ?>
				</fieldset>
				<p class="description"><?php esc_html_e( 'Only items of the ticked types show a popup and get the "BS Exit Popup" box.', 'bs-exit-popup' ); ?></p>
			</td>
		</tr>
	</table>
	</div>

	<div class="bs-admin-section">
	<h2><?php esc_html_e( 'When it shows', 'bs-exit-popup' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="bs-exit-popup-delay"><?php esc_html_e( 'Seconds on the page first', 'bs-exit-popup' ); ?></label></th>
			<td>
				<input type="number" id="bs-exit-popup-delay" class="small-text" min="0" max="60" name="<?php echo esc_attr( $bs_exit_popup_name( 'delay_seconds' ) ); ?>" value="<?php echo esc_attr( (string) $bs_exit_popup_settings['delay_seconds'] ); ?>">
				<p class="description"><?php esc_html_e( 'The popup does not open before the visitor has been on the page this long.', 'bs-exit-popup' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="bs-exit-popup-repeat"><?php esc_html_e( 'Days before showing again', 'bs-exit-popup' ); ?></label></th>
			<td>
				<input type="number" id="bs-exit-popup-repeat" class="small-text" min="0" max="365" name="<?php echo esc_attr( $bs_exit_popup_name( 'repeat_days' ) ); ?>" value="<?php echo esc_attr( (string) $bs_exit_popup_settings['repeat_days'] ); ?>">
				<p class="description"><?php esc_html_e( 'A visitor who saw a popup sees none, on any page, for this many days. 0 = once per browser session. The time of the last popup is remembered in the visitor\'s browser (local storage, no cookie).', 'bs-exit-popup' ); ?></p>
			</td>
		</tr>
	</table>
	</div>

	<?php submit_button(); ?>
</form>
