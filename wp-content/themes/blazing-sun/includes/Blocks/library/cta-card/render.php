<?php
/**
 * BS CTA Card — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
if ( '' === $bs_title ) {
	return;
}
$bs_text   = bs_block_string( $attributes, 'text' );
$bs_button = bs_block_string( $attributes, 'buttonText' );
$bs_url    = bs_block_string( $attributes, 'buttonUrl' );
?>
<aside <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-cta' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_image( $attributes, 'image', 'bs-cta__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
	<div class="bs-cta__copy">
		<p class="bs-cta__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></p>
		<?php if ( '' !== $bs_text ) : ?>
			<div class="bs-cta__text"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
		<?php endif; ?>
	</div>
	<?php if ( '' !== $bs_button && '' !== $bs_url ) : ?>
		<a class="bs-cta__btn" href="<?php echo esc_url( $bs_url ); ?>"><?php echo esc_html( $bs_button ); ?></a>
	<?php endif; ?>
</aside>
