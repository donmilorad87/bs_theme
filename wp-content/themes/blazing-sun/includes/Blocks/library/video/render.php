<?php
/**
 * BS Video — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_video = bs_block_video( bs_block_string( $attributes, 'url' ) );
if ( '' === $bs_video['src'] ) {
	return;
}
$bs_title  = bs_block_string( $attributes, 'title' );
$bs_title  = '' !== $bs_title ? $bs_title : __( 'Video', 'blazing-sun' );
$bs_poster = bs_block_image( $attributes, 'poster', 'bs-video__poster' );
if ( '' === $bs_poster && '' !== $bs_video['thumb'] ) {
	$bs_poster = '<img class="bs-video__poster" src="' . esc_url( $bs_video['thumb'] ) . '" alt="" loading="lazy" decoding="async">';
}
$bs_context = array(
	'playing' => false,
	'src'     => $bs_video['src'],
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-video' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/video" <?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<button type="button" class="bs-video__play" data-wp-on--click="actions.play" data-wp-bind--hidden="context.playing">
		<?php echo $bs_poster; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped above. ?>
		<span class="bs-video__icon" aria-hidden="true"></span>
		<span class="screen-reader-text"><?php /* translators: %s: video title. */ echo esc_html( sprintf( __( 'Play video: %s', 'blazing-sun' ), $bs_title ) ); ?></span>
	</button>
	<iframe class="bs-video__frame" title="<?php echo esc_attr( $bs_title ); ?>" hidden data-wp-bind--hidden="!context.playing" data-wp-bind--src="state.src" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy"></iframe>
</div>
