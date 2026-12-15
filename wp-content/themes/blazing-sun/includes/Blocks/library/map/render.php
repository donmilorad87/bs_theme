<?php
/**
 * BS Map — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

$bs_address = bs_block_string( $attributes, 'address' );
if ( '' === $bs_address ) {
	return;
}
$bs_height = isset( $attributes['height'] ) ? min( 900, max( 160, (int) $attributes['height'] ) ) : 360;
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-map' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<iframe class="bs-map__frame" title="<?php /* translators: %s: address. */ echo esc_attr( sprintf( __( 'Map: %s', 'blazing-sun' ), $bs_address ) ); ?>" src="<?php echo esc_url( 'https://www.google.com/maps?output=embed&q=' . rawurlencode( $bs_address ) ); ?>" height="<?php echo esc_attr( (string) $bs_height ); ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
</div>
