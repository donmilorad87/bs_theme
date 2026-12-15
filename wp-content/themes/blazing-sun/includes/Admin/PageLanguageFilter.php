<?php
/**
 * Page Language Filter — admin list-table dropdown for Pages.
 *
 * Filters pages by the bs_language post-meta value.
 *
 * @package BlazingSun\Admin
 */

namespace BlazingSun\Admin;

class PageLanguageFilter extends AbstractLanguageFilter {

	private const META_KEY = 'bs_language';

	protected function post_type(): string {
		return 'page';
	}

	protected function css_handle(): string {
		return 'bs-page-language-filter';
	}

	protected function css_path(): string {
		return 'assets/admin/css/page-language-filter.css';
	}

	protected function count_by_language(): array {
		global $wpdb;

		$statuses     = array( 'publish', 'draft', 'pending', 'private' );
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		$sql = "
			SELECT pm.meta_value AS lang, COUNT(*) AS cnt
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			WHERE pm.meta_key = %s
			  AND p.post_type = %s
			  AND p.post_status IN ({$placeholders})
			GROUP BY pm.meta_value
		";

		$params  = array_merge( array( self::META_KEY, $this->post_type() ), $statuses );
		$results = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		$counts = array();
		for ( $i = 0, $len = count( $results ); $i < $len && $i < static::MAX_LANGUAGES; $i++ ) {
			$counts[ $results[ $i ]->lang ] = (int) $results[ $i ]->cnt;
		}

		return $counts;
	}

	protected function apply_filter( \WP_Query $query, string $iso2 ): void {
		$existing = $query->get( 'meta_query' );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$existing[] = array(
			'key'     => self::META_KEY,
			'value'   => $iso2,
			'compare' => '=',
		);

		$query->set( 'meta_query', $existing );
	}
}
