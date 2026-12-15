<?php
/**
 * BS Image Slider — render.
 *
 * A scroll-snap track: it swipes and scrolls with no script; view.js adds the
 * arrows, dots, looping and autoplay.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_items = array();
foreach ( bs_block_items( $attributes, 'items' ) as $bs_row ) {
	if ( '' !== bs_block_image( $bs_row, 'image', '' ) ) {
		$bs_items[] = $bs_row;
	}
}
if ( array() === $bs_items ) {
	return;
}
$bs_flag     = static fn( string $key, bool $fallback ): bool => isset( $attributes[ $key ] ) ? (bool) $attributes[ $key ] : $fallback;
$bs_number   = static fn( string $key, int $fallback, int $min, int $max ): int => min( $max, max( $min, isset( $attributes[ $key ] ) ? (int) $attributes[ $key ] : $fallback ) );
$bs_count    = count( $bs_items );
$bs_per_view = $bs_number( 'perView', 1, 1, 6 );
$bs_many     = $bs_count > $bs_per_view;
$bs_label    = bs_block_string( $attributes, 'label' );
$bs_label    = '' !== $bs_label ? $bs_label : __( 'Image slider', 'blazing-sun' );
$bs_context  = array(
	'index'    => 0,
	'count'    => $bs_count,
	'loop'     => $bs_flag( 'loop', false ),
	'autoplay' => $bs_many && $bs_flag( 'autoplay', false ),
	'delay'    => $bs_number( 'delay', 3000, 1000, 60000 ),
);
// The same answer view.js gives, so the first dot is marked before any script runs.
wp_interactivity_state(
	'blazing-sun/image-slider',
	array(
		'isCurrent' => static function (): bool {
			$bs_slider = wp_interactivity_get_context();
			return ( $bs_slider['index'] ?? 0 ) === ( $bs_slider['dot'] ?? -1 );
		},
	)
);
$bs_style = '--bs-islider-per-view:' . $bs_per_view . ';--bs-islider-gap:' . $bs_number( 'gap', 16, 0, 80 ) . 'px;';
?>
<section
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core.
	echo get_block_wrapper_attributes(
		array(
			'class' => 'bs-islider',
			'style' => $bs_style,
		)
	);
	?>
	aria-roledescription="carousel"
	aria-label="<?php echo esc_attr( $bs_label ); ?>"
	data-wp-interactive="blazing-sun/image-slider"
	<?php echo wp_interactivity_data_wp_context( $bs_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>
	data-wp-init="callbacks.init"
	data-wp-on--mouseenter="actions.pause"
	data-wp-on--mouseleave="actions.resume"
	data-wp-on--focusin="actions.pause"
	data-wp-on--focusout="actions.resume"
>
	<div class="bs-islider__track" tabindex="0" data-wp-on-async--scroll="callbacks.onScroll">
		<?php foreach ( $bs_items as $bs_index => $bs_row ) : ?>
			<?php
			$bs_url = bs_block_string( $bs_row, 'url' );
			$bs_alt = bs_block_string( $bs_row, 'alt' );
			$bs_img = '<img class="bs-islider__img" src="' . esc_url( bs_block_string( $bs_row, 'imageUrl' ) ) . '" alt="' . esc_attr( $bs_alt ) . '" loading="' . ( 0 === $bs_index ? 'eager' : 'lazy' ) . '" decoding="async">';
			$bs_id  = isset( $bs_row['imageId'] ) ? absint( $bs_row['imageId'] ) : 0;
			if ( $bs_id > 0 ) {
				$bs_core_img = wp_get_attachment_image(
					$bs_id,
					'large',
					false,
					array(
						'class'   => 'bs-islider__img',
						'alt'     => $bs_alt,
						'loading' => 0 === $bs_index ? 'eager' : 'lazy',
					)
				);
				$bs_img      = '' !== $bs_core_img ? $bs_core_img : $bs_img;
			}
			?>
			<div class="bs-islider__slide" role="group" aria-roledescription="slide" aria-label="<?php /* translators: 1: slide number, 2: number of slides. */ echo esc_attr( sprintf( __( '%1$d of %2$d', 'blazing-sun' ), $bs_index + 1, $bs_count ) ); ?>">
				<?php if ( '' !== $bs_url ) : ?>
					<a href="<?php echo esc_url( $bs_url ); ?>"><?php echo $bs_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped above. ?></a>
				<?php else : ?>
					<?php echo $bs_img; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by core or escaped above. ?>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( $bs_many && $bs_flag( 'nav', true ) ) : ?>
		<button type="button" class="bs-islider__arrow bs-islider__arrow--prev" data-wp-on--click="actions.prev" aria-label="<?php esc_attr_e( 'Previous slide', 'blazing-sun' ); ?>">&#8249;</button>
		<button type="button" class="bs-islider__arrow bs-islider__arrow--next" data-wp-on--click="actions.next" aria-label="<?php esc_attr_e( 'Next slide', 'blazing-sun' ); ?>">&#8250;</button>
	<?php endif; ?>
	<?php if ( $bs_many && $bs_flag( 'pagination', true ) ) : ?>
		<div class="bs-islider__dots">
			<?php foreach ( array_keys( $bs_items ) as $bs_index ) : ?>
				<button type="button" class="bs-islider__dot<?php echo 0 === $bs_index ? ' is-current' : ''; ?>" <?php echo wp_interactivity_data_wp_context( array( 'dot' => $bs_index ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> data-wp-on--click="actions.go" data-wp-class--is-current="state.isCurrent" aria-label="<?php /* translators: %d: slide number. */ echo esc_attr( sprintf( __( 'Go to slide %d', 'blazing-sun' ), $bs_index + 1 ) ); ?>"></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>
