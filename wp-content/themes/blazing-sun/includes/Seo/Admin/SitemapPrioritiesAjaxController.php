<?php
/**
 * SitemapPrioritiesAjaxController — paginated list + bulk-save per-post
 * sitemap priority/changefreq values.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\SitemapIndex;
use WP_Query;

final class SitemapPrioritiesAjaxController {

	private const PER_PAGE    = 20;
	private const MAX_ITEMS   = 100;
	private const MAX_SAVES   = 200;
	private const PRIORITIES  = array( 'auto', '0.1', '0.2', '0.3', '0.4', '0.5', '0.6', '0.7', '0.8', '0.9', '1.0' );
	private const CHANGEFREQS = array( 'auto', 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never' );

	public function __construct( private readonly AjaxRequestParser $parser ) {}

	public function get_list(): void {
		$this->parser->verify();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$page      = isset( $_POST['page'] ) ? max( 1, (int) $_POST['page'] ) : 1;
		$post_type = isset( $_POST['post_type'] ) ? sanitize_text_field( wp_unslash( $_POST['post_type'] ) ) : 'any';
		$search    = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$args = array(
			'post_type'      => 'any' === $post_type ? array( 'page', 'post' ) : $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $page,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$query = new WP_Query( $args );
		$items = array();
		$count = 0;
		foreach ( $query->posts as $post ) {
			if ( $count >= self::MAX_ITEMS ) {
				break;
			}
			++$count;

			$priority   = get_post_meta( $post->ID, 'bs_seo_sitemap_priority', true );
			$changefreq = get_post_meta( $post->ID, 'bs_seo_sitemap_changefreq', true );

			$items[] = array(
				'id'         => $post->ID,
				'title'      => $post->post_title,
				'post_type'  => $post->post_type,
				'url'        => get_permalink( $post->ID ),
				'priority'   => '' !== $priority ? $priority : 'auto',
				'changefreq' => '' !== $changefreq ? $changefreq : 'auto',
			);
		}

		wp_send_json_success(
			array(
				'items'       => $items,
				'total'       => (int) $query->found_posts,
				'total_pages' => (int) $query->max_num_pages,
				'page'        => $page,
			),
		);
	}

	public function save_bulk(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$raw_items      = is_array( $input['items'] ?? null ) ? $input['items'] : array();
		$saved          = 0;
		$count          = 0;
		$affected_types = array();

		foreach ( $raw_items as $item ) {
			if ( $count >= self::MAX_SAVES ) {
				break;
			}
			++$count;

			$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( $id <= 0 ) {
				continue;
			}
			$priority   = isset( $item['priority'] ) ? sanitize_text_field( (string) $item['priority'] ) : 'auto';
			$changefreq = isset( $item['changefreq'] ) ? sanitize_text_field( (string) $item['changefreq'] ) : 'auto';
			if ( ! in_array( $priority, self::PRIORITIES, true ) ) {
				$priority = 'auto';
			}
			if ( ! in_array( $changefreq, self::CHANGEFREQS, true ) ) {
				$changefreq = 'auto';
			}

			$this->apply_meta( $id, 'bs_seo_sitemap_priority', $priority );
			$this->apply_meta( $id, 'bs_seo_sitemap_changefreq', $changefreq );

			$post = get_post( $id );
			if ( $post ) {
				$affected_types[ $post->post_type ] = true;
			}
			++$saved;
		}

		foreach ( array_keys( $affected_types ) as $post_type ) {
			delete_transient( 'bs_sitemap_' . $post_type );
		}
		SitemapIndex::clear_cache();

		wp_send_json_success(
			array(
				/* translators: %d: number of items updated. */
				'message' => sprintf( __( 'Saved %d item(s).', 'blazing-sun' ), $saved ),
				'saved'   => $saved,
			),
		);
	}

	private function apply_meta( int $post_id, string $key, string $value ): void {
		if ( 'auto' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}
}
