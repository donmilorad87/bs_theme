<?php
/**
 * CategoryTreeBuilder — format category terms into sitemap tree items.
 *
 * Filters the category list through the language's category marker +
 * removes the built-in "uncategorized" bucket. Returns a flat array the
 * admin tree UI consumes directly.
 *
 * @package BlazingSun\Seo\Sitemap\Tree
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Sitemap\Tree;

use BlazingSun\Seo\Language\LanguageTaxonomyResolver;

final class CategoryTreeBuilder {

	private const MAX_ITEMS = 500;

	public function __construct( private readonly LanguageTaxonomyResolver $taxonomy ) {}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function build( string $iso2 ): array {
		$terms = $this->fetch_terms( $iso2 );
		$out   = array();
		$count = 0;

		foreach ( $terms as $term ) {
			if ( $count >= self::MAX_ITEMS ) {
				break;
			}
			++$count;

			$link     = get_term_link( $term );
			$priority = get_term_meta( $term->term_id, 'bs_seo_sitemap_priority', true );
			$freq     = get_term_meta( $term->term_id, 'bs_seo_sitemap_changefreq', true );

			$out[] = array(
				'id'         => $term->term_id,
				'title'      => $term->name,
				'url'        => is_wp_error( $link ) ? '' : $link,
				'edit_url'   => get_edit_term_link( $term->term_id, 'category' ),
				'priority'   => '' !== $priority ? $priority : 'auto',
				'changefreq' => '' !== $freq ? $freq : 'auto',
				'excluded'   => false,
				'lastmod'    => '',
			);
		}
		return $out;
	}

	/**
	 * @return array<int, \WP_Term>
	 */
	private function fetch_terms( string $iso2 ): array {
		$args = array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'number'     => self::MAX_ITEMS,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( '' === $iso2 ) {
			$args['parent'] = 0;
			$terms          = get_terms( $args );
			return is_array( $terms ) ? $terms : array();
		}

		$term_ids         = $this->taxonomy->category_ids( $iso2 );
		$uncategorized_id = $this->uncategorized_id();
		if ( $uncategorized_id > 0 && ! empty( $term_ids ) ) {
			$term_ids = array_values( array_diff( $term_ids, array( $uncategorized_id ) ) );
		}
		if ( empty( $term_ids ) ) {
			return array();
		}

		$args['include'] = $term_ids;
		$terms           = get_terms( $args );
		return is_array( $terms ) ? $terms : array();
	}

	private function uncategorized_id(): int {
		$term = get_term_by( 'slug', 'uncategorized', 'category' );
		if ( $term && ! is_wp_error( $term ) ) {
			return (int) $term->term_id;
		}
		return 0;
	}
}
