<?php
/**
 * LanguageTaxonomyManager — creates/resolves the WordPress category +
 * tag terms that mark a language on posts, and handles their lifecycle
 * (slug, case-insensitive name matching, child-set enumeration).
 *
 * Extracted from ThemeSettings to keep the Languages AJAX controller
 * focused on request/response and let taxonomy knowledge live in one
 * testable place.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class LanguageTaxonomyManager {

	private const MAX_CHILDREN = 500;

	public function ensure_category( string $native_name ): int {
		if ( ! taxonomy_exists( 'category' ) ) {
			return 0;
		}
		$native_name = trim( $native_name );
		if ( '' === $native_name ) {
			return 0;
		}
		$slug = sanitize_title( $native_name );
		if ( '' === $slug ) {
			return 0;
		}

		$term = get_term_by( 'slug', $slug, 'category' );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}

		$name = $this->capitalize_native_name( $native_name );
		if ( '' === $name ) {
			$name = $native_name;
		}
		$inserted = wp_insert_term( $name, 'category', array( 'slug' => $slug ) );
		if ( is_wp_error( $inserted ) || empty( $inserted['term_id'] ) ) {
			return 0;
		}
		return (int) $inserted['term_id'];
	}

	public function ensure_tag( string $iso2 ): int {
		if ( ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}
		$iso2 = sanitize_key( $iso2 );
		if ( '' === $iso2 ) {
			return 0;
		}

		$term = get_term_by( 'slug', $iso2, 'post_tag' );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}
		$inserted = wp_insert_term( strtoupper( $iso2 ), 'post_tag', array( 'slug' => $iso2 ) );
		if ( is_wp_error( $inserted ) || empty( $inserted['term_id'] ) ) {
			return 0;
		}
		return (int) $inserted['term_id'];
	}

	public function category_id_by_native( string $native_name ): int {
		if ( ! taxonomy_exists( 'category' ) ) {
			return 0;
		}
		$native_name = trim( $native_name );
		if ( '' === $native_name ) {
			return 0;
		}
		$slug = sanitize_title( $native_name );
		$term = $slug ? get_term_by( 'slug', $slug, 'category' ) : null;
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}
		$term = get_term_by( 'name', $native_name, 'category' );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}
		return 0;
	}

	public function tag_id_by_iso2( string $iso2 ): int {
		if ( ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}
		$iso2 = sanitize_key( $iso2 );
		if ( '' === $iso2 ) {
			return 0;
		}
		$term = get_term_by( 'slug', $iso2, 'post_tag' );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}
		$term = get_term_by( 'name', strtoupper( $iso2 ), 'post_tag' );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}
		return 0;
	}

	/**
	 * @return array<int, int>
	 */
	public function category_ids_with_children( int $parent_id ): array {
		if ( $parent_id <= 0 || ! taxonomy_exists( 'category' ) ) {
			return array();
		}
		$ids      = array( $parent_id );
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
			foreach ( $children as $cid ) {
				$ids[] = (int) $cid;
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	private function capitalize_native_name( string $name ): string {
		$name = trim( $name );
		if ( '' === $name ) {
			return '';
		}
		if ( function_exists( 'mb_convert_case' ) ) {
			return (string) mb_convert_case( $name, MB_CASE_TITLE, 'UTF-8' );
		}
		return ucwords( $name );
	}
}
