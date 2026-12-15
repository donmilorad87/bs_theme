<?php
/**
 * BS Steps Card — render.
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
	$bs_body .= '<li class="bs-steps-card__step"><div><h3 class="bs-icard__cell-title">' . esc_html( bs_block_string( $bs_row, 'title' ) ) . '</h3>';
	$bs_body .= '' !== bs_block_string( $bs_row, 'text' ) ? '<p class="bs-icard__cell-text">' . bs_block_inline( bs_block_string( $bs_row, 'text' ) ) . '</p>' : '';
	$bs_body .= '</div></li>';
}

$bs_body = '' !== $bs_body ? '<ol class="bs-steps-card__list">' . $bs_body . '</ol>' : '';
echo bs_block_info_card( $attributes, 'bs-steps-card', $bs_body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shell escapes its own parts; the body is escaped above.
