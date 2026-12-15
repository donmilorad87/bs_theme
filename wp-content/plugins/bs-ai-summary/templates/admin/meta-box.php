<?php
/**
 * Post edit screen box.
 *
 * Expects $bs_ai_summary: hidden, custom, page (services, prompt), field, field_custom, field_page, nonce_action, nonce_field.
 *
 * @package BlazingSun\AiSummary
 */

use BlazingSun\AiSummary\Service\Settings;

defined( 'ABSPATH' ) || exit;

wp_nonce_field( $bs_ai_summary['nonce_action'], $bs_ai_summary['nonce_field'] );
?>
<p>
	<label>
		<input type="checkbox" name="<?php echo esc_attr( $bs_ai_summary['field'] ); ?>" value="1" <?php checked( $bs_ai_summary['hidden'] ); ?>>
		<?php esc_html_e( 'Hide the "summarize with AI" buttons on this page', 'bs-ai-summary' ); ?>
	</label>
</p>
<p>
	<label>
		<input type="checkbox" name="<?php echo esc_attr( $bs_ai_summary['field_custom'] ); ?>" value="1" <?php checked( $bs_ai_summary['custom'] ); ?>>
		<?php esc_html_e( 'Use the assistants and the question below on this page', 'bs-ai-summary' ); ?>
	</label>
	<br><span class="description"><?php esc_html_e( 'Not ticked: the page follows the BS AI Summary settings.', 'bs-ai-summary' ); ?></span>
</p>
<fieldset>
	<legend><strong><?php esc_html_e( 'AI assistants', 'bs-ai-summary' ); ?></strong></legend>
	<?php // Empty value: the list is submitted even when nothing is ticked. ?>
	<input type="hidden" name="<?php echo esc_attr( $bs_ai_summary['field_page'] ); ?>[services][]" value="">
	<?php foreach ( Settings::SERVICES as $bs_ai_summary_key => $bs_ai_summary_service ) : ?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( $bs_ai_summary['field_page'] ); ?>[services][]" value="<?php echo esc_attr( $bs_ai_summary_key ); ?>" <?php checked( in_array( $bs_ai_summary_key, $bs_ai_summary['page']['services'], true ) ); ?>>
			<?php echo esc_html( $bs_ai_summary_service['label'] ); ?>
		</label><br>
	<?php endforeach; ?>
</fieldset>
<p>
	<label for="bs-ai-summary-page-prompt"><strong><?php esc_html_e( 'Question for the assistant', 'bs-ai-summary' ); ?></strong></label>
	<textarea id="bs-ai-summary-page-prompt" class="widefat" rows="3" maxlength="500" name="<?php echo esc_attr( $bs_ai_summary['field_page'] ); ?>[prompt]"><?php echo esc_textarea( $bs_ai_summary['page']['prompt'] ); ?></textarea>
	<span class="description"><?php esc_html_e( '{url} is replaced by the address of the page.', 'bs-ai-summary' ); ?></span>
</p>
