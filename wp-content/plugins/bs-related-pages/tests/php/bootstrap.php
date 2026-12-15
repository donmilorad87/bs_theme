<?php
/**
 * PHPUnit bootstrap: autoloader plus stand-ins for the WordPress functions RelatedPagesService uses.
 *
 * Posts live in $GLOBALS['bs_related_pages_test_posts'][ id ] = WP_Post; meta in $GLOBALS['bs_related_pages_test_meta'][ id ].
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

require_once dirname( __DIR__, 2 ) . '/autoload.php';

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions.strip_tags_strip_tags, Squiz.Commenting, Generic.Files.OneObjectStructurePerFile, Generic.Commenting, Universal.Files.SeparateFunctionsFromOO -- stand-ins for WordPress.

if ( ! class_exists( 'WP_Post' ) ) {
	final class WP_Post {
		public int $ID             = 0;
		public string $post_type   = 'page';
		public string $post_status = 'publish';
		public string $post_title  = '';
		public int $post_parent    = 0;
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id = 0 ) {
		return $GLOBALS['bs_related_pages_test_posts'][ (int) $id ] ?? null;
	}

	function get_post_meta( $id, string $key = '', bool $single = false ) {
		return $GLOBALS['bs_related_pages_test_meta'][ (int) $id ] ?? '';
	}

	function get_permalink( $id = 0 ) {
		return 'https://example.com/?p=' . (int) ( is_object( $id ) ? $id->ID : $id );
	}

	function get_the_title( $id = 0 ) {
		return get_post( is_object( $id ) ? $id->ID : $id )->post_title ?? '';
	}

	function is_post_type_hierarchical( string $type ): bool {
		return 'page' === $type;
	}

	function get_option( string $name, $fallback = false ) {
		return $GLOBALS['bs_related_pages_test_options'][ $name ] ?? $fallback;
	}

	function sanitize_key( $key ): string {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}

	/** Children of `post_parent`, published, same type; ignores everything else in $args. */
	function get_posts( array $args = array() ): array {
		$found = array();
		foreach ( $GLOBALS['bs_related_pages_test_posts'] as $post ) {
			$wanted = isset( $args['post_parent'] ) && $post->post_parent === $args['post_parent']
				&& 'publish' === $post->post_status
				&& $post->post_type === $args['post_type'];
			if ( $wanted ) {
				$found[] = $post;
			}
		}

		return $found;
	}

	function absint( $value ): int {
		return abs( (int) $value );
	}

	function sanitize_text_field( $text ): string {
		return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( (string) $text ) ) );
	}
}

/**
 * Adds a post to the fake database.
 */
function bs_related_pages_test_add( int $id, string $title, int $parent_id = 0, string $status = 'publish', string $type = 'page' ): void {
	$post              = new WP_Post();
	$post->ID          = $id;
	$post->post_title  = $title;
	$post->post_parent = $parent_id;
	$post->post_status = $status;
	$post->post_type   = $type;

	$GLOBALS['bs_related_pages_test_posts'][ $id ] = $post;
}
