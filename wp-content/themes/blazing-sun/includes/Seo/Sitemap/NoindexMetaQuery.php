<?php
/**
 * NoindexMetaQuery — shared `meta_query` clause that excludes posts marked
 * "noindex" via the `bs_seo_robots_index` post meta.
 *
 * Extracted from SeoSettings so every sitemap query uses the exact same
 * exclusion semantics. Returning the clause from one place prevents
 * drift between sitemap tree counts and the generated XML.
 *
 * @package BlazingSun\Seo\Sitemap
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Sitemap;

final class NoindexMetaQuery {

	/**
	 * Return a WP_Query meta_query clause that keeps posts which either
	 * have no `bs_seo_robots_index` meta OR have a value other than
	 * `noindex`.
	 *
	 * @return array<int|string, mixed>
	 */
	public function clause(): array {
		return array(
			'relation' => 'OR',
			array(
				'key'     => 'bs_seo_robots_index',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => 'bs_seo_robots_index',
				'value'   => 'noindex',
				'compare' => '!=',
			),
		);
	}
}
