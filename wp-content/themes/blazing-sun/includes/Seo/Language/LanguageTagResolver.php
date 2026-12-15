<?php
/**
 * LanguageTagResolver — tag-term queries scoped by language.
 *
 * Returns the set of `post_tag` terms (or IDs) that appear on published
 * posts in the given language. When a dedicated language tag exists it's
 * always included in the result.
 *
 * @package BlazingSun\Seo\Language
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Language;

use BlazingSun\Seo\Sitemap\NoindexMetaQuery;
use WP_Term;

final class LanguageTagResolver {

	private const MAX_POSTS_SCAN = 5000;
	private const MAX_TAGS       = 500;

	public function __construct(
		private readonly LanguageTaxonomyResolver $taxonomy,
		private readonly NoindexMetaQuery $noindex,
	) {}

	/**
	 * @return array<int, WP_Term>
	 */
	public function tag_terms( string $iso2, int $limit ): array {
		$ids = $this->tag_ids( $iso2, $limit );
		if ( empty( $ids ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'include'    => $ids,
				'hide_empty' => false,
				'number'     => max( 1, min( self::MAX_TAGS, $limit ) ),
				'orderby'    => 'name',
				'order'      => 'ASC',
			),
		);
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * @return array<int, int>
	 */
	public function tag_ids( string $iso2, int $limit ): array {
		$limit = max( 1, min( self::MAX_TAGS, $limit ) );
		if ( ! taxonomy_exists( 'post_tag' ) ) {
			return array();
		}

		if ( '' === $iso2 ) {
			$ids = get_terms(
				array(
					'taxonomy'   => 'post_tag',
					'hide_empty' => false,
					'fields'     => 'ids',
					'number'     => $limit,
				),
			);
			return is_array( $ids ) ? array_slice( array_map( 'intval', $ids ), 0, $limit ) : array();
		}

		$language_tag_id = $this->taxonomy->tag_id( $iso2 );
		if ( $language_tag_id <= 0 ) {
			return array();
		}

		$post_ids = $this->posts_with_tag( $language_tag_id );
		if ( empty( $post_ids ) ) {
			return array( $language_tag_id );
		}

		$ids = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'object_ids' => $post_ids,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => $limit,
			),
		);
		$ids = is_array( $ids ) ? array_map( 'intval', $ids ) : array();

		if ( ! in_array( $language_tag_id, $ids, true ) ) {
			$ids[] = $language_tag_id;
		}
		return array_slice( $ids, 0, $limit );
	}

	public function tag_count( string $iso2 ): int {
		return count( $this->tag_ids( $iso2, self::MAX_POSTS_SCAN ) );
	}

	/**
	 * @return array<int, int>
	 */
	private function posts_with_tag( int $tag_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_POSTS_SCAN,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'has_password'   => false,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded scan, upstream caches result.
					array(
						'taxonomy'         => 'post_tag',
						'field'            => 'term_id',
						'terms'            => array( $tag_id ),
						'include_children' => false,
					),
				),
				'meta_query'     => $this->noindex->clause(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded.
			),
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}
}
