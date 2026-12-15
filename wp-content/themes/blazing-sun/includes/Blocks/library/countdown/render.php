<?php
/**
 * BS Countdown — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_date = date_create( bs_block_string( $attributes, 'date' ), wp_timezone() );
if ( '' === bs_block_string( $attributes, 'date' ) || false === $bs_date ) {
	return;
}
$bs_title   = bs_block_string( $attributes, 'title' );
$bs_done    = bs_block_string( $attributes, 'doneText' );
$bs_left    = max( 0, $bs_date->getTimestamp() - time() );
$bs_context = array(
	'target'  => $bs_date->getTimestamp() * 1000,
	'days'    => (string) intdiv( $bs_left, DAY_IN_SECONDS ),
	'hours'   => sprintf( '%02d', intdiv( $bs_left % DAY_IN_SECONDS, HOUR_IN_SECONDS ) ),
	'minutes' => sprintf( '%02d', intdiv( $bs_left % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ) ),
	'seconds' => sprintf( '%02d', $bs_left % MINUTE_IN_SECONDS ),
	'done'    => 0 === $bs_left,
);
$bs_units   = array(
	'days'    => __( 'Days', 'blazing-sun' ),
	'hours'   => __( 'Hours', 'blazing-sun' ),
	'minutes' => __( 'Minutes', 'blazing-sun' ),
	'seconds' => __( 'Seconds', 'blazing-sun' ),
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-countdown' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/countdown" <?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-init="callbacks.init">
	<?php if ( '' !== $bs_title ) : ?>
		<p class="bs-countdown__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></p>
	<?php endif; ?>
	<div class="bs-countdown__units" role="timer" data-wp-bind--hidden="context.done">
		<?php foreach ( $bs_units as $bs_unit => $bs_label ) : ?>
			<div class="bs-countdown__unit">
				<span class="bs-countdown__value" data-wp-text="context.<?php echo esc_attr( $bs_unit ); ?>">0</span>
				<span class="bs-countdown__label"><?php echo esc_html( $bs_label ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( '' !== $bs_done ) : ?>
		<p class="bs-countdown__done" hidden data-wp-bind--hidden="!context.done"><?php echo esc_html( $bs_done ); ?></p>
	<?php endif; ?>
</div>
