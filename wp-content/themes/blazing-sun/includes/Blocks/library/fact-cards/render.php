<?php
/**
 * BS Fact Cards — render.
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
	$bs_body .= '<div class="bs-icard__cell">' . bs_block_image( $bs_row, 'image', 'bs-fact-cards__img' );
	$bs_body .= '' !== bs_block_string( $bs_row, 'label' ) ? '<p class="bs-icard__label">' . esc_html( bs_block_string( $bs_row, 'label' ) ) . '</p>' : '';
	$bs_body .= '<h3 class="bs-icard__cell-title">' . esc_html( bs_block_string( $bs_row, 'title' ) ) . '</h3>';
	$bs_body .= '' !== bs_block_string( $bs_row, 'subtitle' ) ? '<p class="bs-icard__cell-text"><strong>' . esc_html( bs_block_string( $bs_row, 'subtitle' ) ) . '</strong></p>' : '';
	$bs_body .= '' !== bs_block_string( $bs_row, 'text' ) ? '<p class="bs-icard__cell-text">' . bs_block_inline( bs_block_string( $bs_row, 'text' ) ) . '</p>' : '';
	$bs_body .= '</div>';
}

$bs_body = '' !== $bs_body ? '<div class="bs-icard__grid">' . $bs_body . '</div>' : '';
echo bs_block_info_card( $attributes, 'bs-fact-cards', $bs_body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shell escapes its own parts; the body is escaped above.
