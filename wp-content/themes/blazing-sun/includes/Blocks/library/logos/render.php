<?php
/**
 * BS Logos — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_image( $bs_row, 'image', 'bs-logos__img' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-logos' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-logos__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<ul class="bs-logos__list">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li class="bs-logos__item">
				<?php if ( '' !== bs_block_string( $bs_row, 'url' ) ) : ?>
					<a href="<?php echo esc_url( bs_block_string( $bs_row, 'url' ) ); ?>" aria-label="<?php echo esc_attr( bs_block_string( $bs_row, 'name' ) ); ?>"><?php echo bs_block_image( $bs_row, 'image', 'bs-logos__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?></a>
				<?php else : ?>
					<?php echo bs_block_image( $bs_row, 'image', 'bs-logos__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
