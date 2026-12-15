<?php
/**
 * BS Steps — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'text' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'title' ) . bs_block_string( $bs_row, 'text' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( '' === $bs_title && '' === $bs_text && array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-steps' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-steps__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-steps__intro"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
	<?php if ( array() !== $bs_items ) : ?>
		<ol class="bs-steps__list">
			<?php foreach ( $bs_items as $bs_row ) : ?>
				<li class="bs-steps__item">
					<div class="bs-steps__body">
						<?php if ( '' !== bs_block_string( $bs_row, 'title' ) ) : ?>
							<h3 class="bs-steps__heading"><?php echo bs_block_inline( bs_block_string( $bs_row, 'title' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h3>
						<?php endif; ?>
						<div class="bs-steps__text"><?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'text' ) ) ); ?></div>
						<?php echo bs_block_image( $bs_row, 'image', 'bs-steps__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</section>
