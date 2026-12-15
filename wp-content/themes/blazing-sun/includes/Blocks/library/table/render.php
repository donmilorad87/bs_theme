<?php
/**
 * BS Table — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_lines = array_slice( array_filter( array_map( 'trim', explode( "\n", bs_block_string( $attributes, 'rows' ) ) ), 'strlen' ), 0, 200 );
if ( array() === $bs_lines ) {
	return;
}
$bs_caption = bs_block_string( $attributes, 'caption' );
$bs_header  = ! isset( $attributes['headerRow'] ) || $attributes['headerRow'];
?>
<figure <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-table' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<div class="bs-table__scroll" tabindex="0" role="region" aria-label="<?php echo esc_attr( '' !== $bs_caption ? $bs_caption : __( 'Table', 'blazing-sun' ) ); ?>">
		<table class="bs-table__table">
			<?php foreach ( $bs_lines as $bs_index => $bs_line ) : ?>
				<?php $bs_tag = $bs_header && 0 === $bs_index ? 'th' : 'td'; ?>
				<tr>
					<?php foreach ( array_slice( explode( '|', $bs_line ), 0, 20 ) as $bs_cell ) : ?>
						<<?php echo esc_html( $bs_tag ); ?><?php echo 'th' === $bs_tag ? ' scope="col"' : ''; ?>><?php echo bs_block_inline( trim( $bs_cell ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></<?php echo esc_html( $bs_tag ); ?>>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</table>
	</div>
	<?php if ( '' !== $bs_caption ) : ?>
		<figcaption class="bs-table__caption"><?php echo bs_block_inline( $bs_caption ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></figcaption>
	<?php endif; ?>
</figure>
