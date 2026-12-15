<?php
/**
 * Stand-ins for the few WordPress functions the unit-tested classes call.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Generic.CodeAnalysis.UnusedFunctionParameter, Squiz.Commenting.FunctionComment.Missing, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, WordPress.WP.I18n -- WordPress stand-ins for offline tests.
function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html__( string $text, string $domain = 'default' ): string {
	return $text;
}

function esc_html( string $text ): string {
	return $text;
}

function sanitize_text_field( string $text ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $text ) ) );
}

function esc_url_raw( string $url, array $protocols = array() ): string {
	return 1 === preg_match( '/[\s<>"\']/', $url ) ? '' : $url;
}
