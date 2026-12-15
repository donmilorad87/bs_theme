<?php
/**
 * "Listen to this article" player (WordPress Interactivity API).
 *
 * Expects $bs_read_page: audioUrl, duration, totalText, schema.
 *
 * @package BlazingSun\ReadPage
 */

use BlazingSun\ReadPage\Controller\PublicController;

defined( 'ABSPATH' ) || exit;

$bs_read_page_context = array(
	'isPlaying'   => false,
	'started'     => false,
	'current'     => 0,
	'duration'    => $bs_read_page['duration'],
	'currentText' => '0:00',
	'totalText'   => $bs_read_page['totalText'],
	'playLabel'   => __( 'Play', 'bs-read-page' ),
);
$bs_read_page_speeds  = array( '0.5', '0.75', '1', '1.25', '1.5', '2' );

wp_interactivity_state(
	PublicController::STORE,
	array(
		'labels' => array(
			'play'  => __( 'Play', 'bs-read-page' ),
			'pause' => __( 'Pause', 'bs-read-page' ),
		),
	)
);
?>
<div class="bs-read-page" data-bs-no-read
	data-wp-interactive="<?php echo esc_attr( PublicController::STORE ); ?>"
	data-wp-context="<?php echo esc_attr( wp_json_encode( $bs_read_page_context ) ); ?>"
	data-wp-class--bs-read-page--playing="context.isPlaying">

	<audio class="bs-read-page__audio" preload="metadata" src="<?php echo esc_url( $bs_read_page['audioUrl'] ); ?>"
		data-wp-on--loadedmetadata="actions.onMetadata"
		data-wp-on--timeupdate="actions.onTime"
		data-wp-on--play="actions.onPlay"
		data-wp-on--pause="actions.onPause"
		data-wp-on--ended="actions.stop"></audio>

	<div class="bs-read-page__buttons">
		<button type="button" class="bs-read-page__play" aria-label="<?php esc_attr_e( 'Play', 'bs-read-page' ); ?>"
			data-wp-bind--aria-label="context.playLabel" data-wp-on--click="actions.toggle">
			<span class="bs-read-page__icon" aria-hidden="true"></span>
		</button>
		<button type="button" class="bs-read-page__stop" hidden aria-label="<?php esc_attr_e( 'Stop', 'bs-read-page' ); ?>"
			data-wp-bind--hidden="!context.started" data-wp-on--click="actions.stop">
			<span class="bs-read-page__icon bs-read-page__icon--stop" aria-hidden="true"></span>
		</button>
	</div>

	<div class="bs-read-page__main">
		<div class="bs-read-page__row">
			<span class="bs-read-page__label"><?php esc_html_e( 'Listen to this article', 'bs-read-page' ); ?></span>
			<select class="bs-read-page__speed" aria-label="<?php esc_attr_e( 'Playback speed', 'bs-read-page' ); ?>" data-wp-on--change="actions.setSpeed">
				<?php foreach ( $bs_read_page_speeds as $bs_read_page_speed ) : ?>
					<option value="<?php echo esc_attr( $bs_read_page_speed ); ?>" <?php selected( $bs_read_page_speed, '1' ); ?>><?php echo esc_html( $bs_read_page_speed . 'x' ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="bs-read-page__row">
			<input type="range" class="bs-read-page__seek" min="0" step="1" value="0" disabled
				max="<?php echo esc_attr( (string) $bs_read_page['duration'] ); ?>"
				aria-label="<?php esc_attr_e( 'Position in the audio', 'bs-read-page' ); ?>"
				data-wp-bind--max="context.duration" data-wp-bind--value="context.current"
				data-wp-bind--disabled="!context.started" data-wp-on--input="actions.seek">
			<span class="bs-read-page__time">
				<span data-wp-text="context.currentText">0:00</span> / <span data-wp-text="context.totalText"><?php echo esc_html( $bs_read_page['totalText'] ); ?></span>
			</span>
		</div>
	</div>

	<script type="application/ld+json"><?php echo wp_json_encode( $bs_read_page['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ); ?></script>
</div>
