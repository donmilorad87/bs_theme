<?php
/**
 * Blazing Sun Theme → Add-ons → BS AI Summary.
 *
 * Expects $bs_ai_summary: settings (Settings::get()), post_types (WP_Post_Type[]).
 *
 * @package BlazingSun\AiSummary
 */

use BlazingSun\AiSummary\Controller\SettingsController;
use BlazingSun\AiSummary\Service\Settings;

defined( 'ABSPATH' ) || exit;

$bs_ai_summary_settings = $bs_ai_summary['settings'];
$bs_ai_summary_name     = static fn( string $field ): string => Settings::OPTION . '[' . $field . ']';
?>
<div class="wrap bs-admin-page">
	<div class="bs-admin-header">
		<h1><?php esc_html_e( 'BS AI Summary', 'bs-ai-summary' ); ?></h1>
	</div>
	<hr class="wp-header-end">
	<?php settings_errors(); ?>

	<form method="post" action="options.php">
		<?php settings_fields( SettingsController::GROUP ); ?>

		<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Buttons', 'bs-ai-summary' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'AI assistants', 'bs-ai-summary' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'AI assistants', 'bs-ai-summary' ); ?></legend>
						<?php // Empty value: the list is submitted even when nothing is ticked. ?>
						<input type="hidden" name="<?php echo esc_attr( $bs_ai_summary_name( 'services' ) ); ?>[]" value="">
						<?php foreach ( Settings::SERVICES as $bs_ai_summary_key => $bs_ai_summary_service ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $bs_ai_summary_name( 'services' ) ); ?>[]" value="<?php echo esc_attr( $bs_ai_summary_key ); ?>" <?php checked( in_array( $bs_ai_summary_key, $bs_ai_summary_settings['services'], true ) ); ?>>
								<?php echo esc_html( $bs_ai_summary_service['label'] ); ?>
							</label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Each ticked assistant gets a button. The button opens that assistant in a new tab with the question below already typed in.', 'bs-ai-summary' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-ai-summary-prompt"><?php esc_html_e( 'Question for the assistant', 'bs-ai-summary' ); ?></label></th>
				<td>
					<textarea id="bs-ai-summary-prompt" class="large-text" rows="3" maxlength="500" name="<?php echo esc_attr( $bs_ai_summary_name( 'prompt' ) ); ?>"><?php echo esc_textarea( $bs_ai_summary_settings['prompt'] ); ?></textarea>
					<p class="description"><?php esc_html_e( '{url} is replaced by the address of the page. It is added at the end when you leave it out.', 'bs-ai-summary' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="bs-ai-summary-heading"><?php esc_html_e( 'Text before the buttons', 'bs-ai-summary' ); ?></label></th>
				<td>
					<input type="text" id="bs-ai-summary-heading" class="regular-text" maxlength="100" name="<?php echo esc_attr( $bs_ai_summary_name( 'heading' ) ); ?>" value="<?php echo esc_attr( $bs_ai_summary_settings['heading'] ); ?>" placeholder="<?php esc_attr_e( 'Summarize with AI', 'bs-ai-summary' ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty to use "Summarize with AI" in the language of the site.', 'bs-ai-summary' ); ?></p>
				</td>
			</tr>
		</table>
		</div>

		<div class="bs-admin-section">
		<h2><?php esc_html_e( 'Where the buttons show', 'bs-ai-summary' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Content types', 'bs-ai-summary' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Content types', 'bs-ai-summary' ); ?></legend>
						<input type="hidden" name="<?php echo esc_attr( $bs_ai_summary_name( 'post_types' ) ); ?>[]" value="">
						<?php foreach ( $bs_ai_summary['post_types'] as $bs_ai_summary_type ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $bs_ai_summary_name( 'post_types' ) ); ?>[]" value="<?php echo esc_attr( $bs_ai_summary_type->name ); ?>" <?php checked( in_array( $bs_ai_summary_type->name, $bs_ai_summary_settings['post_types'], true ) ); ?>>
								<?php echo esc_html( $bs_ai_summary_type->labels->name ); ?>
							</label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description"><?php esc_html_e( 'The buttons show above the content of every published item of the ticked types. A single page can hide them in its "BS AI Summary" box on the edit screen.', 'bs-ai-summary' ); ?></p>
				</td>
			</tr>
		</table>
		</div>

		<?php submit_button(); ?>
	</form>
</div>
