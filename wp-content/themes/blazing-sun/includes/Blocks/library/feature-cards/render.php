<?php
/**
 * BS Feature Cards — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'text' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'title' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( '' === $bs_title && '' === $bs_text && array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-features' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-features__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-features__intro"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
	<ul class="bs-features__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li class="bs-features__card">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-features__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<div>
					<h3 class="bs-features__heading"><?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></h3>
					<p class="bs-features__text"><?php echo bs_block_inline( bs_block_string( $bs_row, 'text' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></p>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
