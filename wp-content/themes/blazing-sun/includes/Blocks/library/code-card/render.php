<?php
/**
 * BS Code Card — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_code = bs_block_string( $attributes, 'code' );
if ( '' === $bs_code ) {
	return;
}
$bs_title   = bs_block_string( $attributes, 'title' );
$bs_url     = bs_block_string( $attributes, 'titleUrl' );
$bs_label   = bs_block_string( $attributes, 'label' );
$bs_text    = bs_block_string( $attributes, 'description' );
$bs_context = array(
	'url'    => $bs_code,
	'copied' => false,
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-code-card' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/share" <?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<p class="bs-code-card__title">
			<?php if ( '' !== $bs_url ) : ?>
				<a href="<?php echo esc_url( $bs_url ); ?>"><?php echo esc_html( $bs_title ); ?></a>
			<?php else : ?>
				<?php echo esc_html( $bs_title ); ?>
			<?php endif; ?>
		</p>
	<?php endif; ?>
	<?php if ( '' !== $bs_label ) : ?>
		<p class="bs-code-card__label"><?php echo esc_html( $bs_label ); ?></p>
	<?php endif; ?>
	<p class="bs-code-card__code"><?php echo esc_html( $bs_code ); ?></p>
	<button type="button" class="bs-code-card__copy" data-wp-on--click="actions.copy">
		<span data-wp-bind--hidden="context.copied"><?php esc_html_e( 'Copy code', 'blazing-sun' ); ?></span>
		<span hidden data-wp-bind--hidden="!context.copied" role="status"><?php esc_html_e( 'Copied', 'blazing-sun' ); ?></span>
	</button>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-code-card__text"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
</div>
