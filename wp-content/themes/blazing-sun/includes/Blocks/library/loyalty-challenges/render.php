<?php
/**
 * BS Loyalty: Challenges — render.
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
$bs_done = ! empty( $attributes['completed'] );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-challenges' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/slider">
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<ul class="bs-loy__track bs-loy-challenges__track" data-bs-track tabindex="0">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li class="bs-loy__card bs-loy-challenges__card<?php echo $bs_done ? ' is-done' : ''; ?>">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-loy__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<h3 class="bs-loy__card-title">
					<?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?>
					<?php if ( $bs_done ) : ?>
						<span class="bs-loy-challenges__check" aria-hidden="true">&#10003;</span><span class="screen-reader-text"><?php esc_html_e( '(completed)', 'blazing-sun' ); ?></span>
					<?php endif; ?>
				</h3>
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
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="bs-loy__nav">
		<button type="button" class="bs-loy__arrow" data-wp-on--click="actions.prev" aria-label="<?php esc_attr_e( 'Previous', 'blazing-sun' ); ?>">&#8592;</button>
		<button type="button" class="bs-loy__arrow" data-wp-on--click="actions.next" aria-label="<?php esc_attr_e( 'Next', 'blazing-sun' ); ?>">&#8594;</button>
	</div>
</section>
