<?php
/**
 * BS Current Date — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_formats = array(
	'year'       => 'Y',
	'month'      => 'F',
	'month-year' => 'F Y',
	'date'       => (string) get_option( 'date_format', 'F j, Y' ),
);
$bs_format  = bs_block_tag( bs_block_string( $attributes, 'format' ), array_keys( $bs_formats ), 'year' );
?>
<span <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-date' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><?php echo esc_html( (string) wp_date( $bs_formats[ $bs_format ] ) ); ?></span>
