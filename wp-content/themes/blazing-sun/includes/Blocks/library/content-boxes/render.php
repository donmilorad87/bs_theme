<?php
/**
 * BS Content Boxes — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'text' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'title' ) . bs_block_string( $bs_row, 'content' ) ) {
		$bs_row['id'] = wp_unique_id( 'bs-box-' );
		$bs_items[]   = $bs_row;
	}
}
if ( '' === $bs_title && '' === $bs_text && array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-boxes' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-boxes__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-boxes__intro"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
	<?php if ( ! empty( $attributes['showAnchors'] ) && array() !== $bs_items ) : ?>
		<nav class="bs-boxes__nav" aria-label="<?php echo esc_attr( '' !== $bs_title ? wp_strip_all_tags( $bs_title ) : __( 'On this page', 'blazing-sun' ) ); ?>">
			<?php foreach ( $bs_items as $bs_row ) : ?>
				<?php if ( '' !== bs_block_string( $bs_row, 'title' ) ) : ?>
					<a class="bs-boxes__link" href="#<?php echo esc_attr( $bs_row['id'] ); ?>"><?php echo esc_html( wp_strip_all_tags( bs_block_string( $bs_row, 'title' ) ) ); ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<div class="bs-boxes__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<article id="<?php echo esc_attr( $bs_row['id'] ); ?>" class="bs-boxes__box">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-boxes__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<?php if ( '' !== bs_block_string( $bs_row, 'title' ) ) : ?>
					<h3 class="bs-boxes__heading"><?php echo bs_block_inline( bs_block_string( $bs_row, 'title' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h3>
				<?php endif; ?>
				<div class="bs-boxes__content"><?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'content' ) ) ); ?></div>
			</article>
		<?php endforeach; ?>
	</div>
</section>
