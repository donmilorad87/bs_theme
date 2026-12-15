<?php
/**
 * PHPUnit bootstrap: autoloader plus stand-ins for the WordPress functions the services use.
 *
 * Posts live in $GLOBALS['bs_exit_popup_test_posts'][ id ] = WP_Post; page meta in $GLOBALS['bs_exit_popup_test_meta'][ id ].
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/autoload.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, Squiz.Commenting, Generic.Files.OneObjectStructurePerFile, Generic.Commenting, Universal.Files.SeparateFunctionsFromOO -- stand-ins for WordPress.

if ( ! class_exists( 'WP_Post' ) ) {
	final class WP_Post {
		public int $ID             = 0;
		public string $post_type   = 'page';
		public string $post_status = 'publish';
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, $fallback = false ) {
		return $GLOBALS['bs_exit_popup_test_options'][ $name ] ?? $fallback;
	}

	function get_post( $id = 0 ) {
		return $GLOBALS['bs_exit_popup_test_posts'][ (int) $id ] ?? null;
	}

	function get_post_meta( $id, string $key = '', bool $single = false ) {
		return $GLOBALS['bs_exit_popup_test_meta'][ (int) $id ] ?? '';
	}

	function absint( $value ): int {
		return abs( (int) $value );
	}

	function sanitize_key( $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

/**
 * Adds a post to the fake database.
 */
function bs_exit_popup_test_add( int $id, string $type, string $status = 'publish' ): void {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_type   = $type;
	$post->post_status = $status;

	$GLOBALS['bs_exit_popup_test_posts'][ $id ] = $post;
}
