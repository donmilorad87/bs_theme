<?php
/**
 * BS Sidebar — Dynamic block render.
 *
 * Prints the sidebar of one side when the page layout shows it (see
 * BlazingSun\Sidebar\LayoutRules). The blocks inside are the template's own
 * default content, used when neither the page nor the global sidebar has any.
 *
 * Receives $attributes and $content from WordPress.
 *
 * @package BlazingSun
 */

use BlazingSun\Sidebar\Sidebar;

$bs_position = isset( $attributes['position'] ) && 'right' === $attributes['position'] ? 'right' : 'left';
$bs_sidebar  = Sidebar::content( $bs_position, (string) $content );

if ( '' === $bs_sidebar ) {
	return;
}

$bs_attributes = get_block_wrapper_attributes(
	array(
		'class'      => 'bs-sb bs-sb--' . $bs_position,
		'aria-label' => Sidebar::label( $bs_position ),
	)
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrapper attributes are escaped by core; the content is rendered blocks, the same trust as post content.
echo '<aside ' . $bs_attributes . '>' . $bs_sidebar . '</aside>';
