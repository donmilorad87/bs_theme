<?php
/**
 * PHPUnit bootstrap: autoloader plus stand-ins for the WordPress functions Settings uses.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/autoload.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, Squiz.Commenting.FunctionComment.Missing -- stand-ins for WordPress functions; wp_strip_all_tags() does not exist here.

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, $fallback = false ) {
		return $GLOBALS['bs_ai_summary_test_options'][ $name ] ?? $fallback;
	}

	function sanitize_text_field( $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) );
	}

	function sanitize_textarea_field( $text ): string {
		return trim( strip_tags( (string) $text ) );
	}

	function sanitize_key( $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
