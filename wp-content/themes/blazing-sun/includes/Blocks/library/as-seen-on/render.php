<?php
/**
 * BS As Seen On — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

// The design holds five logos: label + 5 fills a 3 x 2 grid on mobile.
$bs_max_logos = 5;
$bs_items     = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( count( $bs_items ) < $bs_max_logos && '' !== bs_block_image( $bs_row, 'image', '' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
$bs_label = bs_block_string( $attributes, 'label' );
$bs_label = '' !== $bs_label ? $bs_label : __( 'As seen on', 'blazing-sun' );
$bs_id    = wp_unique_id( 'bs-seen-' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-seen' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> aria-labelledby="<?php echo esc_attr( $bs_id ); ?>">
	<div class="bs-seen__inner">
		<h2 id="<?php echo esc_attr( $bs_id ); ?>" class="bs-seen__label"><?php echo esc_html( $bs_label ); ?></h2>
		<ul class="bs-seen__list">
			<?php foreach ( $bs_items as $bs_row ) : ?>
				<li class="bs-seen__logo">
					<span class="screen-reader-text"><?php echo esc_html( bs_block_string( $bs_row, 'name' ) ); ?></span>
					<?php echo bs_block_image( $bs_row, 'image', 'bs-seen__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
</section>
