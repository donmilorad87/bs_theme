<?php
/**
 * BS Slider — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_image( $bs_row, 'image', '' ) . bs_block_string( $bs_row, 'title' ) . bs_block_string( $bs_row, 'text' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
$bs_label = bs_block_string( $attributes, 'label' );
$bs_label = '' !== $bs_label ? $bs_label : __( 'Slides', 'blazing-sun' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-slider' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> aria-roledescription="carousel" aria-label="<?php echo esc_attr( $bs_label ); ?>" data-wp-interactive="blazing-sun/slider">
	<div class="bs-slider__track" tabindex="0">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<div class="bs-slider__slide" role="group" aria-roledescription="slide">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-slider__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<?php if ( '' !== bs_block_string( $bs_row, 'title' ) . bs_block_string( $bs_row, 'text' ) ) : ?>
					<div class="bs-slider__body">
						<?php if ( '' !== bs_block_string( $bs_row, 'title' ) ) : ?>
							<h3 class="bs-slider__heading"><?php echo bs_block_inline( bs_block_string( $bs_row, 'title' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h3>
						<?php endif; ?>
						<?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'text' ) ) ); ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( count( $bs_items ) > 1 ) : ?>
		<div class="bs-slider__nav">
			<button type="button" class="bs-slider__btn" data-wp-on--click="actions.prev" aria-label="<?php esc_attr_e( 'Previous slide', 'blazing-sun' ); ?>">&#8592;</button>
			<button type="button" class="bs-slider__btn" data-wp-on--click="actions.next" aria-label="<?php esc_attr_e( 'Next slide', 'blazing-sun' ); ?>">&#8594;</button>
		</div>
	<?php endif; ?>
</section>
