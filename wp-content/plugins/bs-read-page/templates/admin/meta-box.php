<?php
/**
 * "Read Page" meta box.
 *
 * Expects $bs_read_page: post_id, view (state, status, audioUrl, error), configured, browser, text, instructions, ajax_url, nonce.
 *
 * @package BlazingSun\ReadPage
 */

defined( 'ABSPATH' ) || exit;

$bs_read_page_strings = array(
	'processing' => __( 'Creating audio… this can take a few minutes. You can keep editing.', 'bs-read-page' ),
	'done'       => __( 'Audio is ready.', 'bs-read-page' ),
	'failed'     => __( 'Audio was not created:', 'bs-read-page' ),
	'network'    => __( 'The request failed. Please try again.', 'bs-read-page' ),
	'timeout'    => __( 'Still working. Reload the page later to see the result.', 'bs-read-page' ),
);
?>
<div class="bs-read-page-box"
	data-post-id="<?php echo esc_attr( (string) $bs_read_page['post_id'] ); ?>"
	data-ajax-url="<?php echo esc_url( $bs_read_page['ajax_url'] ); ?>"
	data-nonce="<?php echo esc_attr( $bs_read_page['nonce'] ); ?>"
	data-status="<?php echo esc_attr( $bs_read_page['view']['status'] ); ?>"
	data-strings="<?php echo esc_attr( wp_json_encode( $bs_read_page_strings ) ); ?>">

	<p>
		<label>
			<input type="checkbox" class="bs-read-page-box__state" <?php checked( $bs_read_page['view']['state'] ); ?>>
			<?php esc_html_e( 'Show the audio player on this page', 'bs-read-page' ); ?>
		</label>
	</p>

	<p>
		<label for="bs-read-page-text"><strong><?php esc_html_e( 'Text that will be read', 'bs-read-page' ); ?></strong></label>
		<textarea id="bs-read-page-text" class="bs-read-page-box__text widefat" rows="8" readonly><?php echo esc_textarea( $bs_read_page['text'] ); ?></textarea>
		<span class="description">
			<?php /* translators: %s: number of characters */ ?>
			<span class="bs-read-page-box__count" data-template="<?php esc_attr_e( '%s characters, from the last saved version.', 'bs-read-page' ); ?>"></span>
		</span>
	</p>
	<p>
		<button type="button" class="button bs-read-page-box__scan"><?php esc_html_e( 'Scan page again', 'bs-read-page' ); ?></button>
	</p>

	<?php if ( $bs_read_page['browser'] ) : ?>
		<p class="description"><?php esc_html_e( 'Engine: browser voice. Visitors hear this text read by their browser; no audio file is needed.', 'bs-read-page' ); ?></p>
	<?php elseif ( ! $bs_read_page['configured'] ) : ?>
		<p class="notice notice-warning inline">
			<?php esc_html_e( 'Add your OpenAI API key to create audio:', 'bs-read-page' ); ?>
			<a href="<?php echo esc_url( menu_page_url( 'bs-read-page', false ) ); ?>"><?php esc_html_e( 'BS Read Page settings', 'bs-read-page' ); ?></a>
		</p>
	<?php endif; ?>

	<p <?php echo $bs_read_page['browser'] ? 'hidden' : ''; ?>>
		<label for="bs-read-page-page-instructions"><strong><?php esc_html_e( 'Reading instructions for this page', 'bs-read-page' ); ?></strong></label>
		<textarea id="bs-read-page-page-instructions" class="bs-read-page-box__instructions widefat" rows="4" maxlength="4096"
			placeholder="<?php esc_attr_e( 'Empty: the instructions from the BS Read Page settings are used.', 'bs-read-page' ); ?>"><?php echo esc_textarea( $bs_read_page['instructions'] ); ?></textarea>
		<span class="description"><?php esc_html_e( 'Tone, pace, character for this page only. Saved and used when you create the audio.', 'bs-read-page' ); ?></span>
	</p>

	<p <?php echo $bs_read_page['browser'] ? 'hidden' : ''; ?>>
		<button type="button" class="button button-primary bs-read-page-box__generate" <?php disabled( ! $bs_read_page['configured'] ); ?>>
			<?php echo '' === $bs_read_page['view']['audioUrl'] ? esc_html__( 'Create audio', 'bs-read-page' ) : esc_html__( 'Create audio again', 'bs-read-page' ); ?>
		</button>
		<span class="spinner bs-read-page-box__spinner" aria-hidden="true"></span>
	</p>

	<p class="bs-read-page-box__message" role="status" aria-live="polite"><?php echo esc_html( $bs_read_page['view']['error'] ); ?></p>

	<audio class="bs-read-page-box__audio" controls preload="none"
		<?php echo '' === $bs_read_page['view']['audioUrl'] || $bs_read_page['browser'] ? 'hidden' : ''; ?>
		src="<?php echo esc_url( $bs_read_page['view']['audioUrl'] ); ?>"></audio>
</div>
