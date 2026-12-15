<?php
/**
 * BS Loyalty: Banner — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
if ( '' === $bs_title ) {
	return;
}
$bs_eyebrow = bs_block_string( $attributes, 'eyebrow' );
$bs_text    = bs_block_string( $attributes, 'text' );
$bs_button  = bs_block_string( $attributes, 'buttonText' );
$bs_url     = bs_block_string( $attributes, 'buttonUrl' );
$bs_items   = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'text' ) ) {
		$bs_items[] = $bs_row;
	}
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-banner' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<div class="bs-loy-banner__inner">
		<?php if ( '' !== $bs_eyebrow ) : ?>
			<p class="bs-loy-banner__eyebrow"><?php echo esc_html( $bs_eyebrow ); ?></p>
		<?php endif; ?>
		<h2 class="bs-loy-banner__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
		<?php if ( '' !== $bs_text ) : ?>
			<div class="bs-loy-banner__text"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== $bs_button && '' !== $bs_url ) : ?>
			<a class="bs-loy-banner__btn" href="<?php echo esc_url( $bs_url ); ?>"><?php echo esc_html( $bs_button ); ?></a>
		<?php endif; ?>
		<?php if ( array() !== $bs_items ) : ?>
			<ul class="bs-loy-banner__items">
				<?php foreach ( $bs_items as $bs_row ) : ?>
					<li class="bs-loy-banner__item"><?php echo bs_block_image( $bs_row, 'image', 'bs-loy-banner__icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?><?php echo esc_html( bs_block_string( $bs_row, 'text' ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
</section>
