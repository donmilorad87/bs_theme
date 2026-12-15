<?php
/**
 * BS Meet Our Experts — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'name' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
$bs_title  = bs_block_string( $attributes, 'title' );
$bs_title  = '' !== $bs_title ? $bs_title : __( 'Meet our experts', 'blazing-sun' );
$bs_text   = bs_block_string( $attributes, 'text' );
$bs_button = bs_block_string( $attributes, 'buttonText' );
$bs_url    = bs_block_string( $attributes, 'buttonUrl' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-experts' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<h2 class="bs-experts__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-experts__intro"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
	<ul class="bs-experts__grid">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<li class="bs-experts__item">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-experts__photo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<div>
					<p class="bs-experts__name">
						<?php if ( '' !== bs_block_string( $bs_row, 'url' ) ) : ?>
							<a href="<?php echo esc_url( bs_block_string( $bs_row, 'url' ) ); ?>"><?php echo esc_html( bs_block_string( $bs_row, 'name' ) ); ?></a>
						<?php else : ?>
							<?php echo esc_html( bs_block_string( $bs_row, 'name' ) ); ?>
						<?php endif; ?>
					</p>
					<p class="bs-experts__text"><?php echo esc_html( bs_block_string( $bs_row, 'text' ) ); ?></p>
				</div>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( '' !== $bs_button && '' !== $bs_url ) : ?>
		<a class="bs-experts__btn" href="<?php echo esc_url( $bs_url ); ?>"><?php echo esc_html( $bs_button ); ?></a>
	<?php endif; ?>
</section>
