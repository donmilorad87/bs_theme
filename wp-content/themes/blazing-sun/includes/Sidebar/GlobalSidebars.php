<?php
/**
 * GlobalSidebars — the "Sidebars" post type (Appearance → Sidebars): one entry
 * per side and language, edited in the block editor with any blocks.
 *
 * @package BlazingSun\Sidebar
 */

declare(strict_types=1);

namespace BlazingSun\Sidebar;

use WP_Post;

final class GlobalSidebars {

	public const POST_TYPE     = 'bs_sidebar';
	public const META_POSITION = '_bs_sidebar_position';
	/** Same key as pages use; empty = every language. */
	public const META_LANGUAGE = 'bs_language';

	private const MAX_ENTRIES = 50;

	/** @var array<string,string> Rendered content per side, for this request. */
	private static array $rendered = array();

	/**
	 * Rendered blocks of the global sidebar for a side in the visitor's language, or ''.
	 */
	public static function content( string $side ): string {
		if ( ! isset( self::$rendered[ $side ] ) ) {
			$id = self::find( $side, self::language(), self::default_language() );
			// get_post( 0 ) would return the current page.
			$post                    = $id > 0 ? get_post( $id ) : null;
			self::$rendered[ $side ] = $post instanceof WP_Post ? trim( do_blocks( $post->post_content ) ) : '';
		}

		return self::$rendered[ $side ];
	}

	/**
	 * Id of the entry to show for a side, or 0.
	 */
	public static function find( string $side, string $language, string $fallback ): int {
		$ids = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => self::MAX_ENTRIES,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a handful of rows of an admin-only post type.
				'meta_key'         => self::META_POSITION,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
				'meta_value'       => $side,
			)
		);

		$candidates = array();
		foreach ( $ids as $id ) {
			$candidates[] = array(
				'id'       => (int) $id,
				'language' => (string) get_post_meta( (int) $id, self::META_LANGUAGE, true ),
			);
		}

		return LayoutRules::pick_global( $candidates, $language, $fallback );
	}

	public static function language(): string {
		return function_exists( 'bs_get_current_language' ) ? bs_get_current_language() : '';
	}

	public static function default_language(): string {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return '';
		}
		$default = bs_get_language_manager()->get_default();

		return is_array( $default ) ? (string) ( $default['iso2'] ?? '' ) : '';
	}
}
