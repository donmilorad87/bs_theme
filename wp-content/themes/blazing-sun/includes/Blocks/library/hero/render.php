<?php
/**
 * BS Hero — render.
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
$bs_eyebrow = bs_block_string( $attributes, 'eyebrow' );
$bs_button  = bs_block_string( $attributes, 'buttonText' );
$bs_url     = bs_block_string( $attributes, 'buttonUrl' );
$bs_layout  = bs_block_tag( bs_block_string( $attributes, 'layout' ), array( 'center', 'left' ), 'center' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-herob bs-herob--' . $bs_layout ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_image( $attributes, 'image', 'bs-herob__bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
	<div class="bs-herob__inner">
		<?php if ( '' !== $bs_eyebrow ) : ?>
			<p class="bs-herob__eyebrow"><?php echo esc_html( $bs_eyebrow ); ?></p>
		<?php endif; ?>
		<?php if ( '' !== $bs_title ) : ?>
			<h2 class="bs-herob__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
		<?php endif; ?>
		<?php if ( '' !== $bs_text ) : ?>
			<div class="bs-herob__text"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $bs_button && '' !== $bs_url ) : ?>
			<a class="bs-herob__btn" href="<?php echo esc_url( $bs_url ); ?>"><?php echo esc_html( $bs_button ); ?></a>
		<?php endif; ?>
	</div>
</section>
