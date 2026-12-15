<?php
/**
 * BS Country — render.
 *
 * Receives $attributes from WordPress.
 *
 * @package BlazingSun
 */

// The page's locale, for example sr_RS; the country name is written in that same language.
$bs_locale  = function_exists( 'bs_get_current_locale' ) ? (string) bs_get_current_locale() : '';
$bs_locale  = '' !== $bs_locale ? $bs_locale : determine_locale();
$bs_country = function_exists( 'locale_get_display_region' ) ? (string) locale_get_display_region( $bs_locale, $bs_locale ) : '';
$bs_country = '' !== $bs_country ? $bs_country : bs_block_string( $attributes, 'fallback' );
if ( '' === $bs_country ) {
	return;
}
?>
<span <?php echo get_block_wrapper_attributes( array( 'class' => 'bs-country' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><?php echo esc_html( $bs_country ); ?></span>
