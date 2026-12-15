<?php
/**
 * BS Testimonials — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'quote' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-quotes' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-quotes__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<div class="bs-quotes__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<figure class="bs-quotes__item">
				<blockquote class="bs-quotes__quote"><?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'quote' ) ) ); ?></blockquote>
				<figcaption class="bs-quotes__by">
					<?php echo bs_block_image( $bs_row, 'image', 'bs-quotes__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
					<span>
						<span class="bs-quotes__name"><?php echo esc_html( bs_block_string( $bs_row, 'name' ) ); ?></span>
						<span class="bs-quotes__role"><?php echo esc_html( bs_block_string( $bs_row, 'role' ) ); ?></span>
					</span>
				</figcaption>
			</figure>
		<?php endforeach; ?>
	</div>
</section>
