<?php
/**
 * DashboardAjaxController — SEO dashboard list + bulk analyze + ping search engines.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Contracts\Http\HttpClient;
use BlazingSun\Seo\SeoSettings;
use WP_Query;

final class DashboardAjaxController {

	private const PER_PAGE         = 20;
	private const MAX_ITEMS        = 100;
	private const MAX_BULK_ANALYZE = 50;
	private const SCORE_THRESHOLD  = 70;
	private const PING_TIMEOUT     = 10;

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly HttpClient $http,
	) {}

	public function get(): void {
		$this->parser->verify();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked the nonce already.
		$page      = isset( $_POST['page'] ) ? max( 1, (int) $_POST['page'] ) : 1;
		$post_type = isset( $_POST['post_type'] ) ? sanitize_text_field( wp_unslash( $_POST['post_type'] ) ) : 'any';
		$search    = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$lang      = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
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
		if ( '' !== $lang ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded admin dashboard query.
				array(
					'key'   => 'bs_language',
					'value' => $lang,
				),
			);
		}

		$query = new WP_Query( $args );

		$items         = array();
		$scored_above  = 0;
		$missing_meta  = 0;
		$noindex_count = 0;
		$count         = 0;
		foreach ( $query->posts as $post ) {
			if ( $count >= self::MAX_ITEMS ) {
				break;
			}
			++$count;

			$meta_title = get_post_meta( $post->ID, 'bs_seo_title', true );
			$meta_desc  = get_post_meta( $post->ID, 'bs_seo_description', true );
			$focus_kw   = get_post_meta( $post->ID, 'bs_seo_focus_keyword', true );
			$score      = (int) get_post_meta( $post->ID, 'bs_seo_score', true );
			$robots     = get_post_meta( $post->ID, 'bs_seo_robots_index', true );

			if ( $score >= self::SCORE_THRESHOLD ) {
				++$scored_above;
			}
			if ( '' === $meta_title && '' === $meta_desc ) {
				++$missing_meta;
			}
			if ( 'noindex' === $robots ) {
				++$noindex_count;
			}

			$items[] = array(
				'id'               => $post->ID,
				'title'            => $post->post_title,
				'post_type'        => $post->post_type,
				'url'              => get_permalink( $post->ID ),
				'edit_url'         => get_edit_post_link( $post->ID, 'raw' ),
				'meta_title'       => $meta_title,
				'meta_description' => $meta_desc,
				'focus_keyword'    => $focus_kw,
				'score'            => $score,
				'robots'           => $robots,
			);
		}

		wp_send_json_success(
			array(
				'cards'       => array(
					'total_pages'     => $query->found_posts,
					'scored_above_70' => $scored_above,
					'missing_meta'    => $missing_meta,
					'noindex'         => $noindex_count,
				),
				'items'       => $items,
				'total'       => $query->found_posts,
				'total_pages' => $query->max_num_pages,
				'page'        => $page,
			),
		);
	}

	public function bulk_analyze(): void {
		$this->parser->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; IDs parsed below.
		$raw = isset( $_POST['post_ids'] ) ? wp_unslash( $_POST['post_ids'] ) : '';
		$ids = is_string( $raw ) ? array_map( 'intval', explode( ',', $raw ) ) : array();

		$updated = 0;
		$count   = 0;
		foreach ( $ids as $id ) {
			if ( $count >= self::MAX_BULK_ANALYZE ) {
				break;
			}
			++$count;
			if ( $id <= 0 ) {
				continue;
			}
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			update_post_meta( $id, 'bs_seo_score', SeoSettings::compute_score( $post ) );
			++$updated;
		}

		wp_send_json_success(
			array(
				/* translators: %d: number of posts analyzed. */
				'message' => sprintf( __( 'Analyzed %d posts.', 'blazing-sun' ), $updated ),
				'updated' => $updated,
			),
		);
	}

	public function ping_search_engines(): void {
		$this->parser->verify();

		$sitemap_url = home_url( '/sitemap_index.xml' );

		$google = $this->http->get(
			'https://www.google.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
			array( 'timeout' => self::PING_TIMEOUT ),
		);
		$bing   = $this->http->get(
			'https://www.bing.com/ping?sitemap=' . rawurlencode( $sitemap_url ),
			array( 'timeout' => self::PING_TIMEOUT ),
		);

		wp_send_json_success(
			array(
				'message' => __( 'Search engines pinged.', 'blazing-sun' ),
				'results' => array(
					'google' => $google->is_success(),
					'bing'   => $bing->is_success(),
				),
			),
		);
	}
}
