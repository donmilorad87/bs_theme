<?php
/**
 * BS Category Grid — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'title' ) && '' !== bs_block_string( $bs_row, 'url' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
?>
<nav <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-catgrid' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> aria-label="<?php esc_attr_e( 'Categories', 'blazing-sun' ); ?>">
	<ul class="bs-catgrid__list">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li>
				<a class="bs-catgrid__card" href="<?php echo esc_url( bs_block_string( $bs_row, 'url' ) ); ?>">
					<?php echo bs_block_image( $bs_row, 'image', 'bs-catgrid__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
					<span class="bs-catgrid__title"><?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
