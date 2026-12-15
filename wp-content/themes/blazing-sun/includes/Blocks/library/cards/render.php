<?php
/**
 * BS Cards — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_text  = bs_block_string( $attributes, 'text' );
$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_string( $bs_row, 'title' ) . bs_block_string( $bs_row, 'text' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( '' === $bs_title && '' === $bs_text && array() === $bs_items ) {
	return;
}
$bs_columns = bs_block_tag( bs_block_string( $attributes, 'columns' ), array( '2', '3', '4' ), '3' );
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-cards' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-cards__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<?php if ( '' !== $bs_text ) : ?>
		<div class="bs-cards__intro"><?php echo wp_kses_post( wpautop( $bs_text ) ); ?></div>
	<?php endif; ?>
	<div class="bs-cards__grid bs-cards__grid--<?php echo esc_attr( $bs_columns ); ?>">
		<?php foreach ( $bs_items as $bs_row ) : ?>
			<article class="bs-cards__card">
				<?php echo bs_block_image( $bs_row, 'image', 'bs-cards__img' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped in bs_block_image(). ?>
				<?php if ( '' !== bs_block_string( $bs_row, 'title' ) ) : ?>
					<h3 class="bs-cards__heading"><?php echo bs_block_inline( bs_block_string( $bs_row, 'title' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h3>
				<?php endif; ?>
				<div class="bs-cards__text"><?php echo wp_kses_post( wpautop( bs_block_string( $bs_row, 'text' ) ) ); ?></div>
				<?php if ( '' !== bs_block_string( $bs_row, 'url' ) ) : ?>
					<a class="bs-cards__link" href="<?php echo esc_url( bs_block_string( $bs_row, 'url' ) ); ?>"><?php echo esc_html( '' !== bs_block_string( $bs_row, 'linkText' ) ? bs_block_string( $bs_row, 'linkText' ) : __( 'Read more', 'blazing-sun' ) ); ?><span class="screen-reader-text">: <?php echo esc_html( wp_strip_all_tags( bs_block_string( $bs_row, 'title' ) ) ); ?></span></a>
				<?php endif; ?>
			</article>
		<?php endforeach; ?>
	</div>
</section>
