<?php
/**
 * BS Info Card — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_body = wp_kses_post( wpautop( bs_block_string( $attributes, 'content' ) ) );
echo bs_block_info_card( $attributes, 'bs-info-card', $bs_body ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the shell escapes its own parts; the body is escaped above.
