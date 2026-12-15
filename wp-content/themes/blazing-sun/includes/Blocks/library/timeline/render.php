<?php
/**
 * BS Timeline — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'text' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'date' ) . bs_block_string( $bs_row, 'title' ) . bs_block_string( $bs_row, 'text' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( '' === $bs_title && '' === $bs_text && array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-timeline' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-timeline__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-timeline__intro"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
	<?php if ( array() !== $bs_items ) : ?>
		<ol class="bs-timeline__list">
			<?php foreach ( $bs_items as $bs_row ) : ?>
				<li class="bs-timeline__item">
					<?php if ( '' !== bs_block_string( $bs_row, 'date' ) ) : ?>
						<span class="bs-timeline__date"><?php echo esc_html( bs_block_string( $bs_row, 'date' ) ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== bs_block_string( $bs_row, 'title' ) ) : ?>
						<h3 class="bs-timeline__heading"><?php echo bs_block_inline( bs_block_string( $bs_row, 'title' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h3>
					<?php endif; ?>
					<?php if ( '' !== bs_block_string( $bs_row, 'text' ) ) : ?>
						<div class="bs-timeline__text"><?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'text' ) ) ); ?></div>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
	<?php endif; ?>
</section>
