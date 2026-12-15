<?php
/**
 * TagTreeBuilder — format tag terms (scoped to a language) into sitemap
 * tree items.
 *
 * @package BlazingSun\Seo\Sitemap\Tree
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Sitemap\Tree;

use BlazingSun\Seo\Language\LanguageTagResolver;

final class TagTreeBuilder {

	private const MAX_ITEMS = 500;

	public function __construct( private readonly LanguageTagResolver $tags ) {}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function build( string $iso2 ): array {
		$terms = $this->tags->tag_terms( $iso2, self::MAX_ITEMS );
		$out   = array();
		$count = 0;

		foreach ( $terms as $term ) {
			if ( $count >= self::MAX_ITEMS ) {
				break;
			}
			++$count;

			$link     = get_term_link( $term, 'post_tag' );
			$priority = get_term_meta( $term->term_id, 'bs_seo_sitemap_priority', true );
			$freq     = get_term_meta( $term->term_id, 'bs_seo_sitemap_changefreq', true );

			$out[] = array(
				'id'         => $term->term_id,
				'title'      => $term->name,
				'url'        => is_wp_error( $link ) ? '' : $link,
				'edit_url'   => get_edit_term_link( $term->term_id, 'post_tag' ),
				'priority'   => '' !== $priority ? $priority : 'auto',
				'changefreq' => '' !== $freq ? $freq : 'auto',
				'excluded'   => false,
				'lastmod'    => '',
			);
		}
		return $out;
	}
}
