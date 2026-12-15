<?php
/**
 * BS Loyalty: Ways to Earn — render.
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
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-earn' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<div class="bs-loy-earn__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<div class="bs-loy__card bs-loy-earn__card">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-loy__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<div>
					<h3 class="bs-loy__card-title"><?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></h3>
					<p class="bs-loy__card-text"><?php echo esc_html( bs_block_string( $bs_row, 'text' ) ); ?></p>
					<?php if ( '' !== bs_block_string( $bs_row, 'badge' ) . bs_block_string( $bs_row, 'badge2' ) ) : ?>
						<div class="bs-loy__badges">
							<?php if ( '' !== bs_block_string( $bs_row, 'badge' ) ) : ?>
								<span class="bs-loy__badge"><?php echo esc_html( bs_block_string( $bs_row, 'badge' ) ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== bs_block_string( $bs_row, 'badge2' ) ) : ?>
								<span class="bs-loy__badge bs-loy__badge--alt"><?php echo esc_html( bs_block_string( $bs_row, 'badge2' ) ); ?></span>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</section>
