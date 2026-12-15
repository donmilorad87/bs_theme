<?php
/**
 * LanguagePostRemover — removes the posts, tags, and categories tied to
 * a language being deleted.
 *
 * Used by the admin "remove language" flow. Each public method is
 * idempotent and returns a count so the controller can build a user
 * message.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class LanguagePostRemover {

	private const MAX_POSTS = 5000;
	private const MAX_TERMS = 500;

	public function __construct( private readonly LanguageTaxonomyManager $taxonomy ) {}

	public function count_pages( string $iso2 ): int {
		if ( '' === $iso2 ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => 'bs_language', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded admin lookup.
				'meta_value'     => $iso2, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- bounded admin lookup.
			),
		);
		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/**
	 * @return array<int, int>
	 */
	public function connected_tag_ids( string $iso2 ): array {
		$tag_id = $this->taxonomy->tag_id_by_iso2( $iso2 );
		if ( $tag_id <= 0 || ! taxonomy_exists( 'post_tag' ) ) {
			return array();
		}

		$post_ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => self::MAX_POSTS,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded admin lookup.
					array(
						'taxonomy'         => 'post_tag',
						'field'            => 'term_id',
						'terms'            => array( $tag_id ),
						'include_children' => false,
					),
				),
			),
		);

		$tag_ids = array( $tag_id );
		if ( is_array( $post_ids ) ) {
			foreach ( $post_ids as $post_id ) {
				$tags = wp_get_object_terms( (int) $post_id, 'post_tag', array( 'fields' => 'ids' ) );
				if ( is_array( $tags ) ) {
					foreach ( $tags as $tid ) {
						$tag_ids[] = (int) $tid;
					}
				}
			}
		}

		return array_values( array_unique( array_filter( $tag_ids ) ) );
	}

	/**
	 * @param array<int, int> $tag_ids
	 */
	public function delete_tags( array $tag_ids ): int {
		if ( empty( $tag_ids ) || ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}
		$removed = 0;
		foreach ( $tag_ids as $tag_id ) {
			$tag_id = (int) $tag_id;
			if ( $tag_id <= 0 ) {
				continue;
			}
			$result = wp_delete_term( $tag_id, 'post_tag' );
			if ( ! is_wp_error( $result ) ) {
				++$removed;
			}
		}
		return $removed;
	}

	public function remove_posts( string $iso2, string $native_name, bool $force_delete ): int {
		$tag_id  = $this->taxonomy->tag_id_by_iso2( $iso2 );
		$cat_id  = $this->taxonomy->category_id_by_native( $native_name );
		$cat_ids = $cat_id > 0 ? $this->taxonomy->category_ids_with_children( $cat_id ) : array();

		if ( $tag_id <= 0 && empty( $cat_ids ) ) {
			return 0;
		}

		$tax_query = array( 'relation' => 'OR' );
		if ( $tag_id > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => array( $tag_id ),
				'include_children' => false,
			);
		}
		if ( ! empty( $cat_ids ) ) {
			$tax_query[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $cat_ids,
				'include_children' => false,
			);
		}

		$post_ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'any',
				'posts_per_page' => self::MAX_POSTS,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded admin removal.
			),
		);
		if ( ! is_array( $post_ids ) || empty( $post_ids ) ) {
			return 0;
		}

		$removed = 0;
		foreach ( $post_ids as $post_id ) {
			if ( wp_delete_post( (int) $post_id, $force_delete ) ) {
				++$removed;
			}
		}
		return $removed;
	}

	public function remove_categories( string $native_name ): int {
		$parent_id = $this->taxonomy->category_id_by_native( $native_name );
		if ( $parent_id <= 0 ) {
			return 0;
		}

		$removed  = 0;
		$children = get_terms(
			array(
				'taxonomy'   => 'category',
				'child_of'   => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => self::MAX_TERMS,
			),
		);
		if ( is_array( $children ) ) {
			foreach ( $children as $cid ) {
				$cid = (int) $cid;
				if ( $cid <= 0 ) {
					continue;
				}
				$result = wp_delete_term( $cid, 'category' );
				if ( ! is_wp_error( $result ) ) {
					++$removed;
				}
			}
		}

		$result = wp_delete_term( $parent_id, 'category' );
		if ( ! is_wp_error( $result ) ) {
			++$removed;
		}
		return $removed;
	}
}
