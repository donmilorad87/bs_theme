<?php
/**
 * BS Callout — render.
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
$bs_variant = bs_block_tag( bs_block_string( $attributes, 'variant' ), array( 'tip', 'note', 'warning', 'highlight' ), 'tip' );
?>
<aside <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-callout bs-callout--' . $bs_variant ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<p class="bs-callout__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></p>
	<?php endif; ?>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-callout__text"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
</aside>
