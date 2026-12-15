<?php
/**
 * BS Loyalty: Reward Packs — render.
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
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-packs' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<div class="bs-loy-packs__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<?php $bs_list = array_slice( array_filter( array_map( 'trim', explode( "\n", bs_block_string( $bs_row, 'list' ) ) ), 'strlen' ), 0, 20 ); ?>
			<div class="bs-loy__card bs-loy-packs__card">
				<div class="bs-loy-packs__media">
					<?php echo bs_block_image( $bs_row, 'image', 'bs-loy-packs__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
					<?php if ( '' !== bs_block_string( $bs_row, 'badge' ) ) : ?>
						<span class="bs-loy__badge bs-loy-packs__badge"><?php echo esc_html( bs_block_string( $bs_row, 'badge' ) ); ?></span>
					<?php endif; ?>
				</div>
				<div class="bs-loy-packs__body">
					<h3 class="bs-loy__card-title"><?php echo esc_html( bs_block_string( $bs_row, 'title' ) ); ?></h3>
					<?php if ( array() !== $bs_list ) : ?>
						<p class="bs-loy__card-text"><?php echo esc_html( implode( ', ', $bs_list ) ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</section>
