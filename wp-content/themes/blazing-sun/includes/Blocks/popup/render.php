<?php
/**
 * BS Popup — Dynamic block render.
 *
 * Receives $attributes and $content (the rendered inner blocks) from WordPress.
 *
 * @package BlazingSun
 */

use BlazingSun\Template\Popup;

$bs_popup_title = isset( $attributes['title'] ) ? (string) $attributes['title'] : '';
if ( '' === $bs_popup_title ) {
	$bs_popup_title = __( 'Details', 'blazing-sun' );
}

$bs_popup_button = isset( $attributes['buttonText'] ) ? (string) $attributes['buttonText'] : '';
if ( '' === $bs_popup_button ) {
	$bs_popup_button = __( 'Open', 'blazing-sun' );
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Popup::render() escapes the heading and button; $content is inner-block HTML already rendered by core; the wrapper attributes are pre-escaped by core.
echo '<div ' . get_block_wrapper_attributes() . '>' . Popup::render(
	array(
		'id'       => wp_unique_id( 'bs-pop-' ),
		'title'    => $bs_popup_title,
		'content'  => $content,
		'position' => isset( $attributes['position'] ) ? (string) $attributes['position'] : 'center',
		'button'   => $bs_popup_button,
	)
) . '</div>';
