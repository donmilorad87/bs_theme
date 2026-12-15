<?php
/**
 * BS Loyalty: Reward Packages — render.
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
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-rewards' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-interactive="blazing-sun/slider">
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<ul class="bs-loy__track bs-loy-rewards__track" data-bs-track tabindex="0">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li class="bs-loy__card bs-loy-rewards__card">
				<div class="bs-loy-rewards__media">
					<?php echo bs_block_image( $bs_row, 'image', 'bs-loy-rewards__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
					<?php if ( '' !== bs_block_string( $bs_row, 'badge' ) ) : ?>
						<span class="bs-loy__badge bs-loy-rewards__badge"><?php echo esc_html( bs_block_string( $bs_row, 'badge' ) ); ?></span>
					<?php endif; ?>
				</div>
				<div class="bs-loy-rewards__body">
					<h3 class="bs-loy__card-title"><?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></h3>
					<p class="bs-loy__card-text"><?php echo esc_html( bs_block_string( $bs_row, 'text' ) ); ?></p>
					<div class="bs-loy-rewards__action">
						<?php if ( '' !== bs_block_string( $bs_row, 'url' ) ) : ?>
							<a class="bs-loy-rewards__link" href="<?php echo esc_url( bs_block_string( $bs_row, 'url' ) ); ?>"><?php echo esc_html( '' !== bs_block_string( $bs_row, 'buttonText' ) ? bs_block_string( $bs_row, 'buttonText' ) : __( 'Redeem', 'blazing-sun' ) ); ?><span class="screen-reader-text">: <?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></span></a>
						<?php endif; ?>
						<?php if ( '' !== bs_block_string( $bs_row, 'cost' ) ) : ?>
							<span class="bs-loy__badge bs-loy__badge--alt"><?php echo esc_html( bs_block_string( $bs_row, 'cost' ) ); ?></span>
						<?php endif; ?>
					</div>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<div class="bs-loy__nav">
		<button type="button" class="bs-loy__arrow" data-wp-on--click="actions.prev" aria-label="<?php esc_attr_e( 'Previous', 'blazing-sun' ); ?>">&#8592;</button>
		<button type="button" class="bs-loy__arrow" data-wp-on--click="actions.next" aria-label="<?php esc_attr_e( 'Next', 'blazing-sun' ); ?>">&#8594;</button>
	</div>
</section>
