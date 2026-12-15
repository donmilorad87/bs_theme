<?php
/**
 * Stand-ins for the WordPress functions Settings uses.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- stand-ins for WordPress functions; wp_strip_all_tags() does not exist here.

// Options and the sanitisers Settings uses.
if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, $fallback = false ) {
		return $GLOBALS['bs_read_page_test_options'][ $name ] ?? $fallback;
	}

	function sanitize_text_field( $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) );
	}

	function sanitize_textarea_field( $text ): string {
		return trim( strip_tags( (string) preg_replace( '#<script.*?</script>#s', '', (string) $text ) ) );
	}
}
