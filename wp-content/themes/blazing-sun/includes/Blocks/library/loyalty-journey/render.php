<?php
/**
 * BS Loyalty: Levels — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'title' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items && '' === bs_block_heading( $attributes, 'bs-loy' ) ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-journey' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<ol class="bs-loy-journey__track">
		<?php foreach ( $bs_items as $bs_index => $bs_row ) : ?>
			<li class="bs-loy-journey__step">
				<span class="bs-loy-journey__num" aria-hidden="true"><?php echo esc_html( (string) ( $bs_index + 1 ) ); ?></span>
				<h3 class="bs-loy__card-title"><?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></h3>
				<?php if ( '' !== bs_block_string( $bs_row, 'points' ) ) : ?>
					<span class="bs-loy-journey__points"><?php echo esc_html( bs_block_string( $bs_row, 'points' ) ); ?></span>
				<?php endif; ?>
				<p class="bs-loy__card-text"><?php echo esc_html( bs_block_string( $bs_row, 'text' ) ); ?></p>
			</li>
		<?php endforeach; ?>
	</ol>
</section>
