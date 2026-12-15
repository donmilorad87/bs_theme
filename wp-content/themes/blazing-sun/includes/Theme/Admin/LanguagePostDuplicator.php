<?php
/**
 * LanguagePostDuplicator — duplicates every post tagged with the default
 * language's marker into a parallel set tagged with a new language's marker.
 *
 * Preserves post meta (excluding language-specific keys), rewrites the
 * category and tag associations so translated posts land under the new
 * language's parent terms, and records a `bs_language_duplicate_of` link
 * on each new post for traceability.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use WP_Post;

final class LanguagePostDuplicator {

	private const MAX_POSTS = 5000;

	public function __construct( private readonly LanguageTaxonomyManager $taxonomy ) {}

	/**
	 * @param array{iso2:string,native_name:string}             $new_lang
	 * @param array{iso2:string,native_name?:string}|null       $default_lang
	 */
	public function duplicate( array $new_lang, ?array $default_lang ): int {
		if ( null === $default_lang ) {
			return 0;
		}

		$new_iso2       = sanitize_key( (string) ( $new_lang['iso2'] ?? '' ) );
		$new_native     = (string) ( $new_lang['native_name'] ?? '' );
		$default_iso2   = sanitize_key( (string) ( $default_lang['iso2'] ?? '' ) );
		$default_native = (string) ( $default_lang['native_name'] ?? $default_iso2 );

		if ( '' === $new_iso2 || '' === $default_iso2 || '' === $new_native ) {
			return 0;
		}

		$default_tag_id  = $this->taxonomy->tag_id_by_iso2( $default_iso2 );
		$default_cat_id  = $this->taxonomy->category_id_by_native( $default_native );
		$default_cat_ids = $default_cat_id > 0 ? $this->taxonomy->category_ids_with_children( $default_cat_id ) : array();

		if ( $default_tag_id <= 0 && empty( $default_cat_ids ) ) {
			return 0;
		}

		$post_ids = $this->find_source_post_ids( $default_tag_id, $default_cat_ids );
		if ( empty( $post_ids ) ) {
			return 0;
		}

		$new_tag_id = $this->taxonomy->ensure_tag( $new_iso2 );
		$new_cat_id = $this->taxonomy->ensure_category( $new_native );

		$duplicated = 0;
		foreach ( $post_ids as $post_id ) {
			$source = get_post( (int) $post_id );
			if ( ! ( $source instanceof WP_Post ) || 'post' !== $source->post_type ) {
				continue;
			}

			$new_id = wp_insert_post(
				array(
					'post_title'    => $source->post_title,
					'post_content'  => $source->post_content,
					'post_excerpt'  => $source->post_excerpt,
					'post_status'   => $source->post_status,
					'post_type'     => 'post',
					'post_author'   => $source->post_author,
					'post_date'     => $source->post_date,
					'post_date_gmt' => $source->post_date_gmt,
					'post_parent'   => 0,
					'menu_order'    => $source->menu_order,
				),
				true,
			);
			if ( is_wp_error( $new_id ) || 0 === $new_id ) {
				continue;
			}

			$this->copy_meta( $source->ID, (int) $new_id );
			$this->rewrite_taxonomies( $source->ID, (int) $new_id, $default_tag_id, $new_tag_id, $default_cat_id, $new_cat_id );
			++$duplicated;
		}

		return $duplicated;
	}

	/**
	 * @param array<int, int> $default_cat_ids
	 * @return array<int, int>
	 */
	private function find_source_post_ids( int $default_tag_id, array $default_cat_ids ): array {
		$tax_query = array( 'relation' => 'OR' );
		if ( $default_tag_id > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => array( $default_tag_id ),
				'include_children' => false,
			);
		}
		if ( ! empty( $default_cat_ids ) ) {
			$tax_query[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $default_cat_ids,
				'include_children' => false,
			);
		}

		$ids = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_POSTS,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'has_password'   => false,
				'tax_query'      => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded language-duplication query.
			),
		);
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	private function copy_meta( int $source_id, int $target_id ): void {
		if ( $source_id <= 0 || $target_id <= 0 ) {
			return;
		}
		$excluded = array(
			'bs_language',
			'bs_locale',
			'bs_translation_group',
			'_edit_lock',
			'_edit_last',
		);
		$meta     = get_post_meta( $source_id );
		if ( empty( $meta ) || ! is_array( $meta ) ) {
			return;
		}
		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, $excluded, true ) ) {
				continue;
			}
			if ( ! is_array( $values ) ) {
				$values = array( $values );
			}
			foreach ( $values as $value ) {
				add_post_meta( $target_id, (string) $key, maybe_unserialize( $value ) );
			}
		}
		update_post_meta( $target_id, 'bs_language_duplicate_of', $source_id );
	}

	private function rewrite_taxonomies(
		int $source_id,
		int $target_id,
		int $default_tag_id,
		int $new_tag_id,
		int $default_parent_cat_id,
		int $new_parent_cat_id
	): void {
		foreach ( get_object_taxonomies( 'post' ) as $taxonomy ) {
			if ( 'category' === $taxonomy ) {
				$this->rewrite_categories( $source_id, $target_id, $default_parent_cat_id, $new_parent_cat_id );
				continue;
			}
			if ( 'post_tag' === $taxonomy ) {
				$this->rewrite_tags( $source_id, $target_id, $default_tag_id, $new_tag_id );
				continue;
			}

			$term_ids = wp_get_object_terms( $source_id, $taxonomy, array( 'fields' => 'ids' ) );
			if ( is_array( $term_ids ) && ! empty( $term_ids ) ) {
				wp_set_object_terms( $target_id, array_map( 'intval', $term_ids ), $taxonomy );
			}
		}
	}

	private function rewrite_categories(
		int $source_id,
		int $target_id,
		int $default_parent_cat_id,
		int $new_parent_cat_id
	): void {
		$cat_ids = wp_get_object_terms( $source_id, 'category', array( 'fields' => 'ids' ) );
		if ( ! is_array( $cat_ids ) || empty( $cat_ids ) ) {
			return;
		}

		$default_child_ids = $default_parent_cat_id > 0 ? $this->taxonomy->category_ids_with_children( $default_parent_cat_id ) : array();
		$new_child_map     = $new_parent_cat_id > 0 ? $this->category_child_slug_map( $new_parent_cat_id ) : array();

		$mapped = array();
		foreach ( $cat_ids as $cat_id ) {
			$cat_id = (int) $cat_id;
			if ( $default_parent_cat_id > 0 && $cat_id === $default_parent_cat_id ) {
				if ( $new_parent_cat_id > 0 ) {
					$mapped[] = $new_parent_cat_id;
				}
				continue;
			}
			if ( $default_parent_cat_id > 0 && in_array( $cat_id, $default_child_ids, true ) ) {
				$term = get_term( $cat_id, 'category' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slug = (string) $term->slug;
					if ( $new_parent_cat_id > 0 && isset( $new_child_map[ $slug ] ) ) {
						$mapped[] = (int) $new_child_map[ $slug ];
					} elseif ( $new_parent_cat_id > 0 ) {
						$mapped[] = $new_parent_cat_id;
					} else {
						$mapped[] = $cat_id;
					}
				}
				continue;
			}
			$mapped[] = $cat_id;
		}

		$mapped = array_values( array_unique( array_filter( array_map( 'intval', $mapped ) ) ) );
		if ( ! empty( $mapped ) ) {
			wp_set_object_terms( $target_id, $mapped, 'category' );
		}
	}

	private function rewrite_tags( int $source_id, int $target_id, int $default_tag_id, int $new_tag_id ): void {
		$tag_ids = wp_get_object_terms( $source_id, 'post_tag', array( 'fields' => 'ids' ) );
		$tag_ids = is_array( $tag_ids ) ? array_map( 'intval', $tag_ids ) : array();

		if ( $default_tag_id > 0 ) {
			$tag_ids = array_diff( $tag_ids, array( $default_tag_id ) );
			if ( $new_tag_id > 0 ) {
				$tag_ids[] = $new_tag_id;
			}
		}

		$tag_ids = array_values( array_unique( array_filter( $tag_ids ) ) );
		if ( ! empty( $tag_ids ) ) {
			wp_set_object_terms( $target_id, $tag_ids, 'post_tag' );
		}
	}

	/**
	 * @return array<string, int>
	 */
	private function category_child_slug_map( int $parent_id ): array {
		if ( $parent_id <= 0 || ! taxonomy_exists( 'category' ) ) {
			return array();
		}
		$children = get_terms(
			array(
				'taxonomy'   => 'category',
				'parent'     => $parent_id,
				'hide_empty' => false,
				'number'     => 500,
			),
		);
		if ( ! is_array( $children ) ) {
			return array();
		}
		$map = array();
		foreach ( $children as $term ) {
			if ( isset( $term->slug, $term->term_id ) ) {
				$map[ (string) $term->slug ] = (int) $term->term_id;
			}
		}
		return $map;
	}
}
