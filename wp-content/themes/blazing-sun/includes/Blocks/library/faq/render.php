<?php
/**
 * BS FAQ — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'question' ) && '' !== bs_block_string( $bs_row, 'answer' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( '' === $bs_title && array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-faq' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/toggle">
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-faq__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<?php foreach ( $bs_items as $bs_row ) : ?>
		<?php $bs_panel_id = wp_unique_id( 'bs-faq-' ); ?>
		<div class="bs-faq__item" <?php echo wp_interactivity_data_wp_context( array( 'open' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-class--is-open="context.open">
			<h3 class="bs-faq__q">
				<button type="button" class="bs-faq__btn" aria-expanded="false" aria-controls="<?php echo esc_attr( $bs_panel_id ); ?>" data-wp-on--click="actions.toggle" data-wp-bind--aria-expanded="context.open">
					<span><?php echo bs_block_inline( bs_block_string( $bs_row, 'question' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></span>
					<span class="bs-faq__icon" aria-hidden="true"></span>
				</button>
			</h3>
			<div id="<?php echo esc_attr( $bs_panel_id ); ?>" class="bs-faq__a" role="region" hidden data-wp-bind--hidden="!context.open">
				<?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'answer' ) ) ); ?>
			</div>
		</div>
	<?php endforeach; ?>
</section>
