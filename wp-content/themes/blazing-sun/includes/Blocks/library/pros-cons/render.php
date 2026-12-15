<?php
/**
 * BS Pros and Cons — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_title = bs_block_string( $attributes, 'title' );
$bs_lists = array(
	'pros' => array( bs_block_string( $attributes, 'prosTitle' ), __( 'Pros', 'blazing-sun' ) ),
	'cons' => array( bs_block_string( $attributes, 'consTitle' ), __( 'Cons', 'blazing-sun' ) ),
);
$bs_rows  = array();
foreach ( array_keys( $bs_lists ) as $bs_kind ) {
	$bs_rows[ $bs_kind ] = array();
	foreach ( bs_block_items( $attributes, $bs_kind ) as $bs_row ) {
		if ( '' !== bs_block_string( $bs_row, 'text' ) ) {
			$bs_rows[ $bs_kind ][] = bs_block_string( $bs_row, 'text' );
		}
	}
}
if ( array() === $bs_rows['pros'] && array() === $bs_rows['cons'] ) {
	return;
}
?>
<section <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-proscons' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $bs_title ) : ?>
		<h2 class="bs-proscons__title"><?php echo bs_block_inline( $bs_title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></h2>
	<?php endif; ?>
	<div class="bs-proscons__grid">
		<?php foreach ( $bs_lists as $bs_kind => $bs_heading ) : ?>
			<?php if ( array() !== $bs_rows[ $bs_kind ] ) : ?>
				<div class="bs-proscons__col bs-proscons__col--<?php echo esc_attr( $bs_kind ); ?>">
					<h3 class="bs-proscons__heading"><?php echo esc_html( '' !== $bs_heading[0] ? $bs_heading[0] : $bs_heading[1] ); ?></h3>
					<ul class="bs-proscons__list">
						<?php foreach ( $bs_rows[ $bs_kind ] as $bs_text ) : ?>
							<li class="bs-proscons__item"><?php echo bs_block_inline( $bs_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in bs_block_inline(). ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>
</section>
