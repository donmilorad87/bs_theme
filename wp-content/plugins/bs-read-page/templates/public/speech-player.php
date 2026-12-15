<?php
/**
 * "Listen to this article" player for the browser-voice engine: the
 * visitor's browser reads the text (Web Speech API), no audio file.
 * Hidden until the script finds speech support.
 *
 * Expects $bs_read_page: text, voice, rate, pitch.
 *
 * @package BlazingSun\ReadPage
 */

defined( 'ABSPATH' ) || exit;

$bs_read_page_speeds = array( '0.5', '0.75', '1', '1.25', '1.5', '2' );
?>
<div class="bs-read-page bs-read-page--speech" data-bs-no-read hidden
	data-voice="<?php echo esc_attr( $bs_read_page['voice'] ); ?>"
	data-rate="<?php echo esc_attr( (string) $bs_read_page['rate'] ); ?>"
	data-pitch="<?php echo esc_attr( (string) $bs_read_page['pitch'] ); ?>"
	data-label-play="<?php esc_attr_e( 'Play', 'bs-read-page' ); ?>"
	data-label-pause="<?php esc_attr_e( 'Pause', 'bs-read-page' ); ?>">

	<div class="bs-read-page__buttons">
		<button type="button" class="bs-read-page__play" aria-label="<?php esc_attr_e( 'Play', 'bs-read-page' ); ?>">
			<span class="bs-read-page__icon" aria-hidden="true"></span>
		</button>
		<button type="button" class="bs-read-page__stop" hidden aria-label="<?php esc_attr_e( 'Stop', 'bs-read-page' ); ?>">
			<span class="bs-read-page__icon bs-read-page__icon--stop" aria-hidden="true"></span>
		</button>
	</div>

	<div class="bs-read-page__main">
		<div class="bs-read-page__row">
			<span class="bs-read-page__label"><?php esc_html_e( 'Listen to this article', 'bs-read-page' ); ?></span>
			<select class="bs-read-page__speed" aria-label="<?php esc_attr_e( 'Playback speed', 'bs-read-page' ); ?>">
				<?php foreach ( $bs_read_page_speeds as $bs_read_page_speed ) : ?>
					<option value="<?php echo esc_attr( $bs_read_page_speed ); ?>" <?php selected( $bs_read_page_speed, '1' ); ?>><?php echo esc_html( $bs_read_page_speed . 'x' ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="bs-read-page__row">
			<progress class="bs-read-page__progress" value="0" max="1" aria-label="<?php esc_attr_e( 'Reading progress', 'bs-read-page' ); ?>"></progress>
		</div>
	</div>

	<script type="application/json" class="bs-read-page__text"><?php echo wp_json_encode( $bs_read_page['text'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
</div>
