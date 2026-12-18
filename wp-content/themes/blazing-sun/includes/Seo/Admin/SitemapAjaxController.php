<?php
/**
 * SitemapAjaxController — save settings, browse tree, save order/items,
 * regenerate caches. Delegates term/post building to the domain services
 * extracted in Phase C.2.
 *
 * @package BlazingSun\Seo\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Seo\Admin;

use BlazingSun\Seo\Language\LanguageAuthorResolver;
use BlazingSun\Seo\Language\LanguageTagResolver;
use BlazingSun\Seo\Language\LanguageTaxonomyResolver;
use BlazingSun\Seo\Sitemap\NoindexMetaQuery;
use BlazingSun\Seo\Sitemap\Tree\AuthorTreeBuilder;
use BlazingSun\Seo\Sitemap\Tree\CategoryTreeBuilder;
use BlazingSun\Seo\Sitemap\Tree\TagTreeBuilder;
use BlazingSun\Seo\SitemapIndex;
use wpdb;
use WP_Query;

final class SitemapAjaxController {

	private const MAX_POST_TYPES = 20;
	private const MAX_LANGUAGES  = 50;
	private const MAX_ITEMS      = 500;
	private const MAX_EXCLUDED   = 1000;

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly LanguageTaxonomyResolver $taxonomy,
		private readonly LanguageTagResolver $tag_resolver,
		private readonly LanguageAuthorResolver $author_resolver,
		private readonly CategoryTreeBuilder $category_tree,
		private readonly TagTreeBuilder $tag_tree,
		private readonly AuthorTreeBuilder $author_tree,
		private readonly NoindexMetaQuery $noindex,
	) {}

	public function save_settings(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$enabled = $this->parser->string( $input, 'sitemap_enabled' );
		if ( '' === $enabled ) {
			$enabled = 'on';
		}
		update_option( 'bs_seo_sitemap_enabled', $enabled );
		update_option( 'bs_seo_sitemap_excluded', $this->parser->string( $input, 'sitemap_excluded' ) );

		if ( is_array( $input['sitemap_post_types'] ?? null ) ) {
			$types      = array();
			$type_count = 0;
			foreach ( $input['sitemap_post_types'] as $slug ) {
				if ( $type_count >= self::MAX_POST_TYPES ) {
					break;
				}
				++$type_count;
				if ( is_string( $slug ) ) {
					$types[] = sanitize_key( $slug );
				}
			}
			update_option( 'bs_seo_sitemap_post_types', wp_json_encode( $types ) );
		}

		flush_rewrite_rules();
		SitemapIndex::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Sitemap settings saved.', 'blazing-sun' ) ) );
	}

	public function tree_types(): void {
		$this->parser->verify();

		$enabled_list = $this->decode_enabled_post_types();
		$langs        = $this->build_languages_list();
		$types        = array();
		$tcount       = 0;

		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type_obj ) {
			if ( $tcount >= self::MAX_POST_TYPES ) {
				break;
			}
			if ( 'attachment' === $type_obj->name ) {
				continue;
			}
			++$tcount;

			$slug    = $type_obj->name;
			$query   = new WP_Query(
				array(
					'post_type'      => $slug,
					'post_status'    => 'publish',
					'posts_per_page' => 1,
					'fields'         => 'ids',
				),
			);
			$types[] = array(
				'slug'    => $slug,
				'label'   => $type_obj->labels->name,
				'count'   => (int) $query->found_posts,
				'enabled' => empty( $enabled_list ) || in_array( $slug, $enabled_list, true ),
			);
		}

		$cat_count = wp_count_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			),
		);
		$types[]   = array(
			'slug'    => 'category',
			'label'   => __( 'Categories', 'blazing-sun' ),
			'count'   => is_wp_error( $cat_count ) ? 0 : (int) $cat_count,
			'enabled' => empty( $enabled_list ) || in_array( 'category', $enabled_list, true ),
		);
		if ( taxonomy_exists( 'post_tag' ) ) {
			$types[] = array(
				'slug'    => 'tag',
				'label'   => __( 'Tags', 'blazing-sun' ),
				'count'   => $this->tag_resolver->tag_count( '' ),
				'enabled' => empty( $enabled_list ) || in_array( 'tag', $enabled_list, true ),
			);
		}
		$types[] = array(
			'slug'    => 'author',
			'label'   => __( 'Authors', 'blazing-sun' ),
			'count'   => $this->author_resolver->author_count( '' ),
			'enabled' => empty( $enabled_list ) || in_array( 'author', $enabled_list, true ),
		);

		wp_send_json_success(
			array(
				'langs' => $langs,
				'types' => $types,
			),
		);
	}

	public function tree_items(): void {
		$this->parser->verify();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() already checked the nonce.
		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'page';
		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( 'category' === $type ) {
			$this->send_items( $this->category_tree->build( $lang ) );
		}
		if ( 'author' === $type ) {
			$this->send_items( $this->author_tree->build( $lang ) );
		}
		if ( 'tag' === $type && taxonomy_exists( 'post_tag' ) ) {
			$this->send_items( $this->tag_tree->build( $lang ) );
		}

		$this->send_items( $this->build_post_items( $type, $lang ) );
	}

	public function lang_counts(): void {
		$this->parser->verify();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify() checked nonce.
		$lang = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '';

		$excluded = $this->decode_excluded_ids();
		$counts   = $this->count_post_types( $lang, $excluded );

		$counts['category'] = $this->count_categories( $lang );
		if ( taxonomy_exists( 'post_tag' ) ) {
			$counts['tag'] = $this->tag_resolver->tag_count( $lang );
		}
		$counts['author'] = $this->author_resolver->author_count( $lang );

		wp_send_json_success( array( 'counts' => $counts ) );
	}

	public function save_order(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$type = isset( $input['type'] ) ? sanitize_key( (string) $input['type'] ) : '';
		$lang = isset( $input['lang'] ) ? sanitize_key( (string) $input['lang'] ) : '';
		if ( '' === $type ) {
			wp_send_json_error( array( 'message' => __( 'Type is required.', 'blazing-sun' ) ) );
			return;
		}

		$ids      = array();
		$id_count = 0;
		foreach ( (array) ( $input['ids'] ?? array() ) as $raw ) {
			if ( $id_count >= self::MAX_ITEMS ) {
				break;
			}
			++$id_count;
			$id = (int) $raw;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		update_option( 'bs_seo_sitemap_order_' . $type . '_' . $lang, wp_json_encode( $ids ), false ); // Read only by the sitemaps.
		delete_transient( 'bs_sitemap_' . $type );
		SitemapIndex::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Order saved.', 'blazing-sun' ) ) );
	}

	public function save_item(): void {
		$this->parser->verify();
		$input = $this->parser->parse_input();

		$id         = (int) ( $input['id'] ?? 0 );
		$priority   = isset( $input['priority'] ) ? sanitize_text_field( (string) $input['priority'] ) : 'auto';
		$changefreq = isset( $input['changefreq'] ) ? sanitize_text_field( (string) $input['changefreq'] ) : 'auto';
		$excluded   = isset( $input['excluded'] ) && (bool) $input['excluded'];

		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid item ID.', 'blazing-sun' ) ) );
			return;
		}

		$priority   = $this->coerce_priority( $priority );
		$changefreq = $this->coerce_changefreq( $changefreq );

		$this->apply_meta( $id, 'bs_seo_sitemap_priority', $priority );
		$this->apply_meta( $id, 'bs_seo_sitemap_changefreq', $changefreq );

		update_option( 'bs_seo_sitemap_excluded', implode( ',', $this->update_excluded_list( $id, $excluded ) ) );
		update_post_meta( $id, 'bs_seo_sitemap_excluded', $excluded ? 'on' : '' );

		$this->bust_sitemap_transients_for_post( $id );
		SitemapIndex::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Item saved.', 'blazing-sun' ) ) );
	}

	public function regenerate(): void {
		$this->parser->verify();

		/** @var wpdb $wpdb */
		global $wpdb;

		$like    = $wpdb->esc_like( '_transient_bs_sitemap_' ) . '%';
		$timeout = $wpdb->esc_like( '_transient_timeout_bs_sitemap_' ) . '%';

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin-only transient cleanup.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin-only transient cleanup.

		SitemapIndex::clear_cache();

		wp_send_json_success( array( 'message' => __( 'Sitemap cache cleared. Will regenerate on next visit.', 'blazing-sun' ) ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $items
	 */
	private function send_items( array $items ): void {
		wp_send_json_success(
			array(
				'items'       => $items,
				'total'       => count( $items ),
				'total_pages' => 1,
				'page'        => 1,
			),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function build_post_items( string $type, string $lang ): array {
		$excluded = $this->decode_excluded_ids();
		$order    = $this->load_saved_order( $type, $lang );

		$args = array(
			'post_type'           => $type,
			'post_status'         => 'publish',
			'posts_per_page'      => -1,
			'orderby'             => 'menu_order',
			'order'               => 'ASC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( '' !== $lang && 'post' === $type ) {
			$tax_query = $this->taxonomy->tax_query( $lang );
			if ( empty( $tax_query ) ) {
				$args['post__in'] = array( 0 );
			} else {
				$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded sitemap admin query.
			}
		} elseif ( '' !== $lang ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded.
				array(
					'key'   => 'bs_language',
					'value' => $lang,
				),
			);
		}

		$query = new WP_Query( $args );
		$posts = $this->apply_saved_order( $query->posts, $order );

		$items = array();
		$count = 0;
		foreach ( $posts as $post ) {
			if ( $count >= self::MAX_ITEMS ) {
				break;
			}
			++$count;

			$priority   = get_post_meta( $post->ID, 'bs_seo_sitemap_priority', true );
			$changefreq = get_post_meta( $post->ID, 'bs_seo_sitemap_changefreq', true );
			$lastmod    = get_post_modified_time( 'Y-m-d H:i', false, $post->ID );

			$items[] = array(
				'id'         => $post->ID,
				'title'      => $post->post_title,
				'url'        => get_permalink( $post->ID ),
				'edit_url'   => get_edit_post_link( $post->ID, 'raw' ),
				'priority'   => '' !== $priority ? $priority : 'auto',
				'changefreq' => '' !== $changefreq ? $changefreq : 'auto',
				'excluded'   => in_array( $post->ID, $excluded, true ),
				'lastmod'    => $lastmod ? $lastmod : '',
			);
		}
		return $items;
	}

	/**
	 * @param array<int, \WP_Post> $posts
	 * @param array<int, int>      $order_ids
	 * @return array<int, \WP_Post>
	 */
	private function apply_saved_order( array $posts, array $order_ids ): array {
		if ( empty( $order_ids ) ) {
			return $posts;
		}

		$pos_map = array();
		foreach ( $order_ids as $idx => $id ) {
			$pos_map[ $id ] = $idx;
		}

		$ordered   = array();
		$remaining = array();
		foreach ( $posts as $post ) {
			if ( isset( $pos_map[ $post->ID ] ) ) {
				$ordered[ $pos_map[ $post->ID ] ] = $post;
			} else {
				$remaining[] = $post;
			}
		}
		ksort( $ordered );
		return array_merge( array_values( $ordered ), $remaining );
	}

	/**
	 * @return array<int, int>
	 */
	private function load_saved_order( string $type, string $lang ): array {
		$raw = get_option( 'bs_seo_sitemap_order_' . $type . '_' . $lang, '' );
		if ( '' === $raw ) {
			return array();
		}
		$decoded = json_decode( (string) $raw, true );
		return is_array( $decoded ) ? array_map( 'intval', $decoded ) : array();
	}

	/**
	 * @return array<int, string>
	 */
	private function decode_enabled_post_types(): array {
		$raw = get_option( 'bs_seo_sitemap_post_types', '' );
		if ( '' === $raw ) {
			return array();
		}
		$decoded = json_decode( (string) $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * @return array<int, int>
	 */
	private function decode_excluded_ids(): array {
		$raw = get_option( 'bs_seo_sitemap_excluded', '' );
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) $raw ) ) ) );
	}

	/**
	 * @return array<int, array{iso2:string,label:string}>
	 */
	private function build_languages_list(): array {
		$langs = array(
			array(
				'iso2'  => '',
				'label' => __( 'All', 'blazing-sun' ),
			),
		);
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return $langs;
		}
		$manager = bs_get_language_manager();
		if ( ! $manager || ! method_exists( $manager, 'get_all' ) ) {
			return $langs;
		}

		$count = 0;
		foreach ( $manager->get_all() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			if ( isset( $lang['enabled'] ) && ! $lang['enabled'] ) {
				continue;
			}
			++$count;
			$langs[] = array(
				'iso2'  => isset( $lang['iso2'] ) ? sanitize_key( $lang['iso2'] ) : '',
				'label' => isset( $lang['native_name'] ) ? sanitize_text_field( $lang['native_name'] ) : '',
			);
		}
		return $langs;
	}

	/**
	 * @param array<int, int> $excluded
	 * @return array<string, int>
	 */
	private function count_post_types( string $lang, array $excluded ): array {
		$counts = array();
		$count  = 0;
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type_obj ) {
			if ( $count >= self::MAX_POST_TYPES ) {
				break;
			}
			if ( 'attachment' === $type_obj->name ) {
				continue;
			}
			++$count;

			$meta_query = array( 'relation' => 'AND' );
			if ( '' !== $lang && 'post' !== $type_obj->name ) {
				$meta_query[] = array(
					'key'   => 'bs_language',
					'value' => $lang,
				);
			}
			$meta_query[] = $this->noindex->clause();

			$args = array(
				'post_type'      => $type_obj->name,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'has_password'   => false,
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin count query.
			);

			if ( '' !== $lang && 'post' === $type_obj->name ) {
				$tax_query = $this->taxonomy->tax_query( $lang );
				if ( empty( $tax_query ) ) {
					$counts[ $type_obj->name ] = 0;
					continue;
				}
				$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- admin count query.
			}
			if ( ! empty( $excluded ) ) {
				$args['post__not_in'] = $excluded;
			}

			$query                     = new WP_Query( $args );
			$counts[ $type_obj->name ] = (int) $query->found_posts;
		}
		return $counts;
	}

	private function count_categories( string $lang ): int {
		if ( '' !== $lang ) {
			$cat_ids          = $this->taxonomy->category_ids( $lang );
			$uncategorized_id = 0;
			$term             = get_term_by( 'slug', 'uncategorized', 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				$uncategorized_id = (int) $term->term_id;
			}
			if ( $uncategorized_id > 0 && ! empty( $cat_ids ) ) {
				$cat_ids = array_values( array_diff( $cat_ids, array( $uncategorized_id ) ) );
			}
			return count( $cat_ids );
		}

		$count = wp_count_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			),
		);
		return is_wp_error( $count ) ? 0 : (int) $count;
	}

	/**
	 * @return array<int, int>
	 */
	private function update_excluded_list( int $id, bool $should_exclude ): array {
		$existing = $this->decode_excluded_ids();

		if ( $should_exclude ) {
			if ( ! in_array( $id, $existing, true ) ) {
				$existing[] = $id;
			}
			return $existing;
		}

		$out   = array();
		$count = 0;
		foreach ( $existing as $eid ) {
			if ( $count >= self::MAX_EXCLUDED ) {
				break;
			}
			++$count;
			if ( $eid !== $id ) {
				$out[] = $eid;
			}
		}
		return $out;
	}

	private function apply_meta( int $post_id, string $key, string $value ): void {
		if ( 'auto' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	private function coerce_priority( string $value ): string {
		$valid = array( 'auto', '0.1', '0.2', '0.3', '0.4', '0.5', '0.6', '0.7', '0.8', '0.9', '1.0' );
		return in_array( $value, $valid, true ) ? $value : 'auto';
	}

	private function coerce_changefreq( string $value ): string {
		$valid = array( 'auto', 'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never' );
		return in_array( $value, $valid, true ) ? $value : 'auto';
	}

	private function bust_sitemap_transients_for_post( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}
		delete_transient( 'bs_sitemap_' . $post->post_type );

		$post_lang = get_post_meta( $post_id, 'bs_language', true );
		if ( '' !== $post_lang ) {
			delete_transient( 'bs_sitemap_' . $post->post_type . '_' . $post_lang );
		}
	}
}
