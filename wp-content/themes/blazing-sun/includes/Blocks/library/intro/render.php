<?php
/**
 * BS Intro — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'text' );
if ( '' === $bs_title && '' === $bs_text ) {
	return;
}
$bs_tag = bs_block_tag( bs_block_string( $attributes, 'level' ), array( 'h1', 'h2' ), 'h1' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-intro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<div class="bs-intro__copy">
		<?php if ( '' !== $bs_title ) : ?>
			<<?php echo esc_html( $bs_tag ); ?> class="bs-intro__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></<?php echo esc_html( $bs_tag ); ?>>
		<?php endif; ?>
		<div class="bs-intro__text"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	</div>
	<?php echo bs_block_image( $attributes, 'image', 'bs-intro__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
</section>
