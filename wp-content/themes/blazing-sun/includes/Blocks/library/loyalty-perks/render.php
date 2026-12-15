<?php
/**
 * BS Loyalty: Member Perks — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'text' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items && '' === bs_block_heading( $attributes, 'bs-loy' ) ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-perks' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<ul class="bs-loy-perks__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li class="bs-loy-perks__pill"><?php echo bs_block_image( $bs_row, 'image', 'bs-loy-perks__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?><span><?php echo esc_html( bs_block_string( $bs_row, 'text' ) ); ?></span></li>
		<?php endforeach; ?>
	</ul>
</section>
