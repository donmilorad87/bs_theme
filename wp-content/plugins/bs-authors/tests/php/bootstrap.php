<?php
/**
 * PHPUnit bootstrap: autoloader plus stand-ins for the WordPress pieces the unit-tested classes use.
 *
 * Posts live in $GLOBALS['bs_authors_test_posts'][ id ] = array( 'post' => WP_Post, 'meta' => array, 'image' => string ).
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/autoload.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, Squiz.Commenting, Generic.Files.OneObjectStructurePerFile, Generic.Commenting, Universal.Files.SeparateFunctionsFromOO -- stand-ins for WordPress; wp_strip_all_tags() does not exist here.

if ( ! class_exists( 'WP_Post' ) ) {
	final class WP_Post {
		public int $ID             = 0;
		public string $post_type   = 'post';
		public string $post_status = 'publish';
		public string $post_title  = '';
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $name, $fallback = false ) {
		return $GLOBALS['bs_authors_test_options'][ $name ] ?? $fallback;
	}

	function get_post( $id = 0 ) {
		return $GLOBALS['bs_authors_test_posts'][ (int) $id ]['post'] ?? null;
	}

	function get_post_type( $id = 0 ) {
		$post = get_post( $id );

		return null === $post ? false : $post->post_type;
	}

	function get_post_meta( $id, string $key = '', bool $single = false ) {
		return $GLOBALS['bs_authors_test_posts'][ (int) $id ]['meta'][ $key ] ?? '';
	}

	function get_permalink( $id = 0 ) {
		return 'https://example.com/authors/' . (int) $id . '/';
	}

	function get_the_post_thumbnail_url( $id = 0, $size = 'post-thumbnail' ) {
		return $GLOBALS['bs_authors_test_posts'][ (int) $id ]['image'] ?? false;
	}

	function home_url( string $path = '' ): string {
		return 'https://example.com' . $path;
	}

	function absint( $value ): int {
		return abs( (int) $value );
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

	function esc_url_raw( $url ): string {
		$url = trim( (string) $url );

		return 1 === preg_match( '#^https?://[^\s<>"]+$#i', $url ) ? $url : '';
	}
}

/**
 * Adds a published author to the fake database.
 *
 * @param int                 $id      Post ID.
 * @param string              $name    Name.
 * @param array<string,mixed> $profile Stored profile.
 * @param string              $status  Post status.
 */
function bs_authors_test_add_author( int $id, string $name, array $profile = array(), string $status = 'publish' ): void {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_type   = 'bs_author';
	$post->post_status = $status;
	$post->post_title  = $name;

	$GLOBALS['bs_authors_test_posts'][ $id ] = array(
		'post' => $post,
		'meta' => array( '_bs_authors_profile' => $profile ),
	);
}

/**
 * Adds a page or post to the fake database.
 *
 * @param int               $id   Post ID.
 * @param string            $type Post type.
 * @param array<string,int> $meta Post meta.
 */
function bs_authors_test_add_page( int $id, string $type = 'post', array $meta = array() ): void {
	$post            = new WP_Post();
	$post->ID        = $id;
	$post->post_type = $type;

	$GLOBALS['bs_authors_test_posts'][ $id ] = array(
		'post' => $post,
		'meta' => $meta,
	);
}
