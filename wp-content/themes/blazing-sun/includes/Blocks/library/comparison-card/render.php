<?php
/**
 * BS Comparison Card — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_body = '';
foreach ( bs_block_items( $attributes, 'items' ) as $bs_index => $bs_row ) {
	if ( '' === bs_block_string( $bs_row, 'title' ) ) {
		continue;
	}
	$bs_name  = esc_html( bs_block_string( $bs_row, 'title' ) );
	$bs_name  = '' !== bs_block_string( $bs_row, 'url' ) ? '<a href="' . esc_url( bs_block_string( $bs_row, 'url' ) ) . '">' . $bs_name . '</a>' : $bs_name;
	$bs_body .= '<li class="bs-comparison-card__row"><div class="bs-comparison-card__name">' . $bs_name . '</div>';
	// At most six values per row, as in the design.
	foreach ( array_slice( array_filter( array_map( 'trim', explode( "\n", bs_block_string( $bs_row, 'cells' ) ) ), 'strlen' ), 0, 6 ) as $bs_line ) {
		$bs_pair  = array_map( 'trim', explode( '|', $bs_line, 2 ) );
		$bs_value = $bs_pair[1] ?? '';
		$bs_body .= '<div class="bs-comparison-card__cell"><div class="bs-icard__label">' . esc_html( $bs_pair[0] ) . '</div>';
		if ( 1 === preg_match( '/^([0-5])\*$/', $bs_value, $bs_match ) ) {
			$bs_stars = (int) $bs_match[1];
			/* translators: %d: number of stars out of five. */
			$bs_body .= '<div class="bs-comparison-card__stars" role="img" aria-label="' . esc_attr( sprintf( __( '%d out of 5', 'blazing-sun' ), $bs_stars ) ) . '">' . str_repeat( '★', $bs_stars ) . '<span class="bs-comparison-card__stars-off">' . str_repeat( '★', 5 - $bs_stars ) . '</span></div>';
		} else {
			$bs_body .= '<div class="bs-comparison-card__value">' . bs_block_inline( $bs_value ) . '</div>';
		}
		$bs_body .= '</div>';
	}
	$bs_body .= '</li>';
}

$bs_body = '' !== $bs_body ? '<ul class="bs-comparison-card__rows">' . $bs_body . '</ul>' : '';
echo bs_block_info_card( $attributes, 'bs-comparison-card', $bs_body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shell escapes its own parts; the body is escaped above.
