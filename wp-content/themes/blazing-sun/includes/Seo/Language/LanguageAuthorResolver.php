<?php
/**
 * LanguageAuthorResolver — resolve author-level questions for a language.
 *
 * Provides: the author IDs that have published posts in a language, a
 * prefixed author archive URL (/{lang}/author/...), per-language last
 * modification timestamps.
 *
 * @package BlazingSun\Seo\Language
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Language;

use BlazingSun\Seo\Sitemap\NoindexMetaQuery;
use wpdb;

final class LanguageAuthorResolver {

	private const MAX_POSTS_FOR_SCAN = 5000;
	private const MAX_RETURNED       = 500;

	public function __construct(
		private readonly LanguageTaxonomyResolver $taxonomy,
		private readonly LanguagePostIdResolver $posts,
		private readonly NoindexMetaQuery $noindex,
	) {}

	/**
	 * Author IDs that have at least one published post in the given language.
	 *
	 * @return array<int, int>
	 */
	public function author_ids( string $iso2, int $limit ): array {
		$limit    = max( 1, min( self::MAX_RETURNED, $limit ) );
		$post_ids = $this->posts->post_ids( $iso2, self::MAX_POSTS_FOR_SCAN, true );
		if ( empty( $post_ids ) ) {
			return array();
		}

		$post_ids = array_values(
			array_filter(
				array_map( 'absint', $post_ids ),
				static fn( int $id ) => $id > 0,
			),
		);
		if ( empty( $post_ids ) ) {
			return array();
		}

		/** @var wpdb $wpdb */
		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		$ids          = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded distinct-author scan; upstream sitemap caches result.
			$wpdb->prepare( "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE ID IN ({$placeholders}) AND post_author > 0", $post_ids ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- {$placeholders} is a literal comma-joined list of %d tokens matched 1:1 with $post_ids.
		);
		$ids          = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		return array_slice( $ids, 0, $limit );
	}

	public function author_count( string $iso2 ): int {
		return count( $this->author_ids( $iso2, self::MAX_POSTS_FOR_SCAN ) );
	}

	/**
	 * Build a language-prefixed author archive URL.
	 */
	public function author_url( int $author_id, string $iso2 ): string {
		$url = get_author_posts_url( $author_id );
		if ( '' === $url || '' === $iso2 ) {
			return $url;
		}

		$iso2 = sanitize_key( $iso2 );
		if ( '' === $iso2 ) {
			return $url;
		}

		$home = trailingslashit( home_url( '/' ) );
		if ( '' === $home || 0 !== strpos( $url, $home ) ) {
			return $url;
		}

		$relative = ltrim( substr( $url, strlen( $home ) ), '/' );
		if ( '' === $relative ) {
			return $url;
		}

		$prefix = $iso2 . '/';
		if ( 0 === strpos( $relative, $prefix ) ) {
			return $url;
		}

		return $home . $prefix . $relative;
	}

	public function last_modified( int $author_id, string $iso2 ): string {
		$tax_query = $this->taxonomy->tax_query( $iso2 );
		if ( empty( $tax_query ) ) {
			return '';
		}

		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'author'         => $author_id,
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded single-post lookup.
				'meta_query'     => $this->noindex->clause(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- same.
			),
		);
		if ( empty( $posts ) ) {
			return '';
		}

		$lastmod = get_post_modified_time( 'Y-m-d H:i', false, $posts[0] );
		return $lastmod ? $lastmod : '';
	}
}
