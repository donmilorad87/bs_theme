<?php
/**
 * HreflangPostsRepository — queries pages + posts that participate in the
 * hreflang cluster, capped at a safety ceiling.
 *
 * Pages come first (ordered by menu_order then title) so the resulting
 * hreflang table groups site-chrome pages above content posts.
 *
 * @package BlazingSun\Seo\Hreflang
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Hreflang;

use WP_Post;

final class HreflangPostsRepository {

	private const MAX_ITEMS = 1200;

	/**
	 * @return array<int, WP_Post>
	 */
	public function find( bool $include_drafts = false ): array {
		$statuses = $include_drafts
			? array( 'publish', 'draft', 'pending', 'future', 'private' )
			: 'publish';

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => $statuses,
				'posts_per_page' => self::MAX_ITEMS,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
			),
		);

		$remaining = self::MAX_ITEMS - count( $pages );
		$posts     = array();
		if ( $remaining > 0 ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => $statuses,
					'posts_per_page' => $remaining,
					'orderby'        => 'date',
					'order'          => 'DESC',
				),
			);
		}

		return array_merge( $pages, $posts );
	}
}
