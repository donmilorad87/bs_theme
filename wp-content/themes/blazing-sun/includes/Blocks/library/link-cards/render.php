<?php
/**
 * BS Link Cards — render.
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
	$bs_url   = bs_block_string( $bs_row, 'url' );
	$bs_link  = '' !== bs_block_string( $bs_row, 'linkText' ) ? bs_block_string( $bs_row, 'linkText' ) : __( 'Read more', 'blazing-sun' );
	$bs_body .= '<div class="bs-icard__cell bs-link-cards__card">';
	$bs_body .= '' !== bs_block_string( $bs_row, 'label' ) ? '<p class="bs-icard__label">' . esc_html( bs_block_string( $bs_row, 'label' ) ) . '</p>' : '';
	$bs_body .= '<h3 class="bs-icard__cell-title">' . esc_html( bs_block_string( $bs_row, 'title' ) ) . '</h3>';
	$bs_body .= '' !== bs_block_string( $bs_row, 'text' ) ? '<p class="bs-icard__cell-text">' . esc_html( bs_block_string( $bs_row, 'text' ) ) . '</p>' : '';
	$bs_body .= '' !== bs_block_string( $bs_row, 'details' ) ? '<p class="bs-icard__cell-text bs-link-cards__details">' . esc_html( bs_block_string( $bs_row, 'details' ) ) . '</p>' : '';
	// The link's ::after covers the card, so the whole card is one click target.
	$bs_body .= '' !== $bs_url ? '<a class="bs-link-cards__link" href="' . esc_url( $bs_url ) . '">' . esc_html( $bs_link ) . '<span class="screen-reader-text">: ' . esc_html( bs_block_string( $bs_row, 'title' ) ) . '</span></a>' : '';
	$bs_body .= '</div>';
}

$bs_body = '' !== $bs_body ? '<div class="bs-icard__grid">' . $bs_body . '</div>' : '';
echo bs_block_info_card( $attributes, 'bs-link-cards', $bs_body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shell escapes its own parts; the body is escaped above.
