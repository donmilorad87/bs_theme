<?php
/**
 * BS Loyalty: Grand Prize — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_card_title = bs_block_string( $attributes, 'cardTitle' );
if ( '' === $bs_card_title && '' === bs_block_heading( $attributes, 'bs-loy' ) ) {
	return;
}
$bs_label     = bs_block_string( $attributes, 'label' );
$bs_card_text = bs_block_string( $attributes, 'cardText' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-loy bs-loy-promo' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo bs_block_heading( $attributes, 'bs-loy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in bs_block_heading(). ?>
	<?php if ( '' !== $bs_card_title ) : ?>
		<div class="bs-loy-promo__card">
			<?php echo bs_block_image( $attributes, 'image', 'bs-loy-promo__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
			<div class="bs-loy-promo__content">
				<?php if ( '' !== $bs_label ) : ?>
					<span class="bs-loy-promo__label"><?php echo esc_html( $bs_label ); ?></span>
				<?php endif; ?>
				<h3 class="bs-loy-promo__title"><?php echo esc_html( $bs_card_title ); ?></h3>
				<?php if ( '' !== $bs_card_text ) : ?>
					<p class="bs-loy-promo__text"><?php echo esc_html( $bs_card_text ); ?></p>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
</section>
