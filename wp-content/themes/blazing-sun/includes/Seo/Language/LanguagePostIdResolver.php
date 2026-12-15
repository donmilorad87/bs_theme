<?php
/**
 * LanguagePostIdResolver — query post IDs belonging to a language.
 *
 * Delegates tax_query construction to LanguageTaxonomyResolver and the
 * noindex exclusion to NoindexMetaQuery.
 *
 * @package BlazingSun\Seo\Language
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Language;

use BlazingSun\Seo\Sitemap\NoindexMetaQuery;

final class LanguagePostIdResolver {

	private const MAX_LIMIT = 5000;

	public function __construct(
		private readonly LanguageTaxonomyResolver $taxonomy,
		private readonly NoindexMetaQuery $noindex,
	) {}

	/**
	 * @return array<int, int>
	 */
	public function post_ids( string $iso2, int $limit, bool $exclude_noindex ): array {
		$limit = max( 1, min( self::MAX_LIMIT, $limit ) );

		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'has_password'   => false,
		);

		if ( '' !== $iso2 ) {
			$tax_query = $this->taxonomy->tax_query( $iso2 );
			if ( empty( $tax_query ) ) {
				return array();
			}
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- sitemap generation; bounded + cached upstream.
		}

		if ( $exclude_noindex ) {
			$args['meta_query'] = $this->noindex->clause(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded sitemap query.
		}

		$ids = get_posts( $args );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}
}
