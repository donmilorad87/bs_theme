<?php
/**
 * LanguageTaxonomyResolver — finds the category term + tag term that
 * represent a given ISO2 language and builds the tax_query clause that
 * filters posts by those markers.
 *
 * The theme's multilang model uses a language-specific category (and an
 * optional tag) as the language marker on posts. This resolver encodes
 * the slug→native_name→ISO uppercase/lowercase fallback chain in one
 * place so every caller agrees on which term IS the language.
 *
 * @package BlazingSun\Seo\Language
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Language;

use BlazingSun\Seo\SitemapIndex;

final class LanguageTaxonomyResolver {

	private const MAX_CHILDREN = 500;

	/**
	 * @return array{iso2:string,native_name:string}
	 */
	public function language_data( string $iso2 ): array {
		foreach ( SitemapIndex::get_enabled_language_data() as $lang_data ) {
			if ( isset( $lang_data['iso2'] ) && $lang_data['iso2'] === $iso2 ) {
				$native = isset( $lang_data['native_name'] ) ? (string) $lang_data['native_name'] : $iso2;
				return array(
					'iso2'        => $iso2,
					'native_name' => $native,
				);
			}
		}
		return array(
			'iso2'        => $iso2,
			'native_name' => $iso2,
		);
	}

	/**
	 * Return the category term IDs that represent this language (the
	 * language's parent category plus all of its children).
	 *
	 * @return array<int, int>
	 */
	public function category_ids( string $iso2 ): array {
		if ( '' === $iso2 || ! taxonomy_exists( 'category' ) ) {
			return array();
		}

		$iso2   = sanitize_key( $iso2 );
		$native = (string) $this->language_data( $iso2 )['native_name'];
		$term   = $this->find_term( 'category', $iso2, $native );
		if ( null === $term ) {
			return array();
		}

		$parent_id = (int) $term->term_id;
		$ids       = array( $parent_id );

		$children = get_terms(
			array(
				'taxonomy'   => 'category',
				'child_of'   => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => self::MAX_CHILDREN,
			),
		);
		if ( is_array( $children ) ) {
			foreach ( $children as $child_id ) {
				$ids[] = (int) $child_id;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Return the single tag term ID that represents this language, or 0
	 * when no matching tag exists.
	 */
	public function tag_id( string $iso2 ): int {
		if ( '' === $iso2 || ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}

		$iso2   = sanitize_key( $iso2 );
		$native = (string) $this->language_data( $iso2 )['native_name'];
		$term   = $this->find_term( 'post_tag', $iso2, $native );

		return null === $term ? 0 : (int) $term->term_id;
	}

	/**
	 * Build a WP_Query `tax_query` array that matches posts tagged or
	 * categorised with this language's markers. Empty array when neither
	 * a category nor tag marker exists.
	 *
	 * @return array<int|string, mixed>
	 */
	public function tax_query( string $iso2 ): array {
		$clauses = array();

		$cat_ids = $this->category_ids( $iso2 );
		if ( ! empty( $cat_ids ) ) {
			$clauses[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $cat_ids,
				'include_children' => false,
			);
		}

		$tag_id = $this->tag_id( $iso2 );
		if ( $tag_id > 0 ) {
			$clauses[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => array( $tag_id ),
				'include_children' => false,
			);
		}

		if ( empty( $clauses ) ) {
			return array();
		}
		if ( 1 === count( $clauses ) ) {
			return array( $clauses[0] );
		}

		return array_merge( array( 'relation' => 'OR' ), $clauses );
	}

	/**
	 * Look up a term by slug (iso2 + native_name slug) then fall back to
	 * name (native_name, uppercase iso, ucfirst iso).
	 */
	private function find_term( string $taxonomy, string $iso2, string $native ): ?object {
		$slug_candidates = array();
		if ( '' !== $iso2 ) {
			$slug_candidates[] = $iso2;
		}
		if ( '' !== $native ) {
			$slug_candidates[] = sanitize_title( $native );
		}
		$slug_candidates = array_values( array_unique( array_filter( $slug_candidates ) ) );

		foreach ( $slug_candidates as $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				return $term;
			}
		}

		$name_candidates = array();
		if ( 'post_tag' === $taxonomy ) {
			/* Tag fallback order: uppercase, ucfirst, raw, native. */
			if ( '' !== $iso2 ) {
				$name_candidates[] = strtoupper( $iso2 );
				$name_candidates[] = ucfirst( $iso2 );
				$name_candidates[] = $iso2;
			}
			if ( '' !== $native ) {
				$name_candidates[] = $native;
			}
		} else {
			/* Category fallback order: native, uppercase, ucfirst. */
			if ( '' !== $native ) {
				$name_candidates[] = $native;
			}
			if ( '' !== $iso2 ) {
				$name_candidates[] = strtoupper( $iso2 );
				$name_candidates[] = ucfirst( $iso2 );
			}
		}
		$name_candidates = array_values( array_unique( array_filter( $name_candidates ) ) );

		foreach ( $name_candidates as $name ) {
			$term = get_term_by( 'name', $name, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				return $term;
			}
		}

		return null;
	}
}
