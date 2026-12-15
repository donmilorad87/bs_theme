<?php
/**
 * Sitemap Pages
 *
 * Renders <urlset> XML for a specific post type (and optionally language).
 * Includes image entries, hreflang alternates, and cache invalidation.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Seo;

use WP_Post;


class SitemapPages {

	/** Cache TTL in seconds (1 hour). */
	public const CACHE_TTL = 3600;

	/** Maximum URLs per sitemap. */
	public const MAX_URLS = 2000;

	/** Maximum images per URL entry. */
	public const MAX_IMAGES = 10;

	/** Maximum hreflang alternates per URL. */
	public const MAX_ALTERNATES = 50;

	/** Maximum sitemap-type slugs accepted from settings. */
	private const MAX_TYPE_SLUGS = 50;

	/** Maximum excluded post IDs accepted from settings. */
	private const MAX_EXCLUDED_IDS = 200;

	/** Maximum languages iterated in cache invalidation. */
	private const MAX_LANG_INVALIDATE = 50;

	/**
	 * Boot cache invalidation hooks.
	 */
	public static function boot(): void {
		assert( function_exists( 'add_action' ), 'add_action must exist' );

		add_action( 'save_post', array( self::class, 'invalidate_cache' ), 10, 1 );
		add_action( 'delete_post', array( self::class, 'invalidate_cache' ), 10, 1 );
		add_action( 'transition_post_status', array( self::class, 'invalidate_cache_on_transition' ), 10, 3 );
	}

	/**
	 * Render the urlset XML for a given post type and language.
	 */
	public function render( string $post_type, string $lang = '' ): void {
		$post_type = sanitize_key( $post_type );
		$lang      = sanitize_key( $lang );

		$extra = self::extra_urlset( $post_type, $lang );
		if ( null !== $extra ) {
			status_header( 200 );
			header( 'Content-Type: text/xml; charset=UTF-8' );
			header( 'X-Robots-Tag: noindex' );
			bs_emit_xml( $extra );
			return;
		}

		if ( ! $this->is_type_enabled( $post_type ) ) {
			status_header( 404 );
			exit;
		}

		if ( 'category' === $post_type ) {
			$this->render_category_sitemap( $lang );
			return;
		}

		if ( 'tag' === $post_type ) {
			$this->render_tag_sitemap( $lang );
			return;
		}

		if ( 'author' === $post_type ) {
			$this->render_author_sitemap( $lang );
			return;
		}

		$valid_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $valid_types['attachment'] );

		if ( ! isset( $valid_types[ $post_type ] ) ) {
			status_header( 404 );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		$cache_key = 'bs_sitemap_' . $post_type . ( '' !== $lang ? '_' . $lang : '' );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_string( $cached ) ) {
			bs_emit_xml( $cached );
			return;
		}

		$xml = $this->build( $post_type, $lang );

		set_transient( $cache_key, $xml, self::CACHE_TTL );

		bs_emit_xml( $xml );
	}

	/**
	 * Sitemap types added by plugins through the bs_sitemap_types filter (e.g. "store"): lowercase letters only, never a
	 * built-in type. Each is listed in the index as {type}-{lang}.xml and filled through bs_sitemap_urls. The type list
	 * of the SEO settings does not apply to them: the plugin that adds one decides whether it is there.
	 *
	 * @return array<int, string>
	 */
	public static function extra_types(): array {
		$types = apply_filters( 'bs_sitemap_types', array() );
		$types = array_filter(
			is_array( $types ) ? $types : array(),
			static fn( $type ): bool => is_string( $type ) && 1 === preg_match( '/^[a-z]{1,20}$/', $type ) && ! in_array( $type, array( 'page', 'post', 'category', 'tag', 'author', 'index' ), true )
		);

		return array_slice( array_values( array_unique( $types ) ), 0, self::MAX_TYPE_SLUGS );
	}

	/**
	 * urlset XML of a type added by a plugin: the bs_sitemap_urls filter gives its addresses for a language, each
	 * array{loc:string, lastmod?:string}. Null when the type was not added.
	 *
	 * @param string $type Sitemap type.
	 * @param string $lang ISO2 language code.
	 */
	public static function extra_urlset( string $type, string $lang ): ?string {
		if ( ! in_array( $type, self::extra_types(), true ) ) {
			return null;
		}
		$urls  = apply_filters( 'bs_sitemap_urls', array(), $type, $lang );
		$parts = array(
			'<?xml version="1.0" encoding="UTF-8"?>',
			'<?xml-stylesheet type="text/xsl" href="' . esc_url( home_url( '/sitemap.xsl' ) ) . '"?>',
			'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
		);
		foreach ( array_slice( is_array( $urls ) ? $urls : array(), 0, self::MAX_URLS ) as $url ) {
			// Raw URL, then escaped once for XML (esc_url's &#038; would be escaped a second time).
			$loc = is_array( $url ) && isset( $url['loc'] ) ? htmlspecialchars( esc_url_raw( (string) $url['loc'] ), ENT_XML1 | ENT_QUOTES, 'UTF-8' ) : '';
			if ( '' === $loc ) {
				continue;
			}
			$lastmod = (string) ( $url['lastmod'] ?? '' );
			$lastmod = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}(T[0-9:.]+(Z|[+-]\d{2}:\d{2}))?$/', $lastmod ) ? "\n    <lastmod>{$lastmod}</lastmod>" : '';
			$parts[] = "  <url>\n    <loc>{$loc}</loc>{$lastmod}\n  </url>";
		}
		$parts[] = '</urlset>';

		return implode( "\n", $parts ) . "\n";
	}

	/**
	 * Build the urlset XML string.
	 */
	private function build( string $post_type, string $lang ): string {
		$exclude_ids     = $this->get_excluded_ids();
		$exclude_ids_map = array_flip( $exclude_ids );

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => self::MAX_URLS,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'has_password'   => false,
		);

		$use_query = true;

		if ( '' !== $lang && 'post' === $post_type ) {
			$tax_query = $this->build_language_tax_query( $lang );

			if ( empty( $tax_query ) ) {
				$use_query = false;
			} else {
				$args['tax_query'] = $tax_query;
			}
		} elseif ( '' !== $lang ) {
			$args['meta_key']   = 'bs_language';
			$args['meta_value'] = sanitize_text_field( $lang );
		}

		$args['meta_query'] = $this->get_noindex_meta_query();

		$posts = $use_query ? get_posts( $args ) : array();

		if ( ! empty( $posts ) ) {
			$all_post_ids = wp_list_pluck( $posts, 'ID' );
			update_postmeta_cache( $all_post_ids );
		}

		$front_page_id = (int) get_option( 'page_on_front' );

		$xsl_url = home_url( '/sitemap.xsl' );
		$parts   = array();
		$parts[] = '<?xml version="1.0" encoding="UTF-8"?>';
		$parts[] = '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl_url ) . '"?>';
		$parts[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">';

		$url_count = 0;

		foreach ( $posts as $post ) {
			if ( $url_count >= self::MAX_URLS ) {
				break;
			}

			if ( isset( $exclude_ids_map[ $post->ID ] ) ) {
				continue;
			}

			++$url_count;

			$permalink  = get_permalink( $post->ID );
			$modified   = get_post_modified_time( 'c', true, $post->ID );
			$priority   = $this->get_priority( $post, $front_page_id );
			$changefreq = $this->get_change_freq( $post );

			$url_parts   = array();
			$url_parts[] = '  <url>';
			$url_parts[] = '    <loc>' . esc_url( $permalink ) . '</loc>';

			if ( $modified ) {
				$url_parts[] = "    <lastmod>{$modified}</lastmod>";
			}

			$url_parts[] = "    <changefreq>{$changefreq}</changefreq>";
			$url_parts[] = "    <priority>{$priority}</priority>";

			$image_xml = $this->build_image_entries( $post );
			if ( '' !== $image_xml ) {
				$url_parts[] = $image_xml;
			}

			$hreflang_xml = $this->build_hreflang_entries( $post );
			if ( '' !== $hreflang_xml ) {
				$url_parts[] = $hreflang_xml;
			}

			$url_parts[] = '  </url>';
			$parts[]     = implode( "\n", $url_parts );
		}

		$parts[] = '</urlset>';

		return implode( "\n", $parts ) . "\n";
	}

	/**
	 * Render category sitemap (taxonomy) for a given language.
	 */
	private function render_category_sitemap( string $lang ): void {
		if ( ! taxonomy_exists( 'category' ) ) {
			status_header( 404 );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		$cache_key = 'bs_sitemap_category' . ( '' !== $lang ? '_' . $lang : '' );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_string( $cached ) ) {
			bs_emit_xml( $cached );
			return;
		}

		$xml = $this->build_category_sitemap( $lang );

		set_transient( $cache_key, $xml, self::CACHE_TTL );

		bs_emit_xml( $xml );
	}

	/**
	 * Build category sitemap XML.
	 */
	private function build_category_sitemap( string $lang ): string {
		$terms = $this->get_category_terms_for_language( $lang );

		$xsl_url = home_url( '/sitemap.xsl' );
		$xml     = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml    .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl_url ) . '"?>' . "\n";
		$xml    .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$count = 0;

		foreach ( $terms as $term ) {
			if ( $count >= self::MAX_URLS ) {
				break;
			}
			++$count;

			$term_link = get_term_link( $term );
			if ( is_wp_error( $term_link ) || empty( $term_link ) ) {
				continue;
			}

			$xml .= "  <url>\n";
			$xml .= '    <loc>' . esc_url( $term_link ) . "</loc>\n";
			$xml .= "    <changefreq>weekly</changefreq>\n";
			$xml .= "    <priority>0.3</priority>\n";
			$xml .= "  </url>\n";
		}

		$xml .= '</urlset>' . "\n";

		return $xml;
	}

	/**
	 * Render tag sitemap for a given language.
	 */
	private function render_tag_sitemap( string $lang ): void {
		if ( ! taxonomy_exists( 'post_tag' ) ) {
			status_header( 404 );
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		$cache_key = 'bs_sitemap_tag' . ( '' !== $lang ? '_' . $lang : '' );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_string( $cached ) ) {
			bs_emit_xml( $cached );
			return;
		}

		$xml = $this->build_tag_sitemap( $lang );

		set_transient( $cache_key, $xml, self::CACHE_TTL );

		bs_emit_xml( $xml );
	}

	/**
	 * Build tag sitemap XML.
	 */
	private function build_tag_sitemap( string $lang ): string {
		$terms = $this->get_tag_terms_for_language( $lang );

		$xsl_url = home_url( '/sitemap.xsl' );
		$xml     = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml    .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl_url ) . '"?>' . "\n";
		$xml    .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$count = 0;

		foreach ( $terms as $term ) {
			if ( $count >= self::MAX_URLS ) {
				break;
			}
			++$count;

			$term_link = get_term_link( $term, 'post_tag' );
			if ( is_wp_error( $term_link ) || empty( $term_link ) ) {
				continue;
			}

			$xml .= "  <url>\n";
			$xml .= '    <loc>' . esc_url( $term_link ) . "</loc>\n";
			$xml .= "    <changefreq>weekly</changefreq>\n";
			$xml .= "    <priority>0.3</priority>\n";
			$xml .= "  </url>\n";
		}

		$xml .= '</urlset>' . "\n";

		return $xml;
	}

	/**
	 * Render author sitemap for a given language.
	 */
	private function render_author_sitemap( string $lang ): void {
		status_header( 200 );
		header( 'Content-Type: text/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		$cache_key = 'bs_sitemap_author' . ( '' !== $lang ? '_' . $lang : '' );
		$cached    = get_transient( $cache_key );

		if ( false !== $cached && is_string( $cached ) ) {
			bs_emit_xml( $cached );
			return;
		}

		$xml = $this->build_author_sitemap( $lang );

		set_transient( $cache_key, $xml, self::CACHE_TTL );

		bs_emit_xml( $xml );
	}

	/**
	 * Build author sitemap XML.
	 */
	private function build_author_sitemap( string $lang ): string {
		$author_ids = $this->get_author_ids_for_language( $lang, self::MAX_URLS );

		$xsl_url = home_url( '/sitemap.xsl' );
		$xml     = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml    .= '<?xml-stylesheet type="text/xsl" href="' . esc_url( $xsl_url ) . '"?>' . "\n";
		$xml    .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$count = 0;

		foreach ( $author_ids as $author_id ) {
			if ( $count >= self::MAX_URLS ) {
				break;
			}
			++$count;

			$author_url = $this->get_author_url_for_language( $author_id, $lang );
			if ( '' === $author_url ) {
				continue;
			}

			$lastmod = $this->get_author_last_mod( $author_id, $lang );

			$xml .= "  <url>\n";
			$xml .= '    <loc>' . esc_url( $author_url ) . "</loc>\n";

			if ( '' !== $lastmod ) {
				$xml .= "    <lastmod>{$lastmod}</lastmod>\n";
			}

			$xml .= "    <changefreq>weekly</changefreq>\n";
			$xml .= "    <priority>0.4</priority>\n";
			$xml .= "  </url>\n";
		}

		$xml .= '</urlset>' . "\n";

		return $xml;
	}

	/**
	 * Build an author URL for a specific language (prefixing /{lang}/ when provided).
	 */
	private function get_author_url_for_language( int $author_id, string $lang ): string {
		$author_url = (string) get_author_posts_url( $author_id );

		if ( '' === $author_url || '' === $lang ) {
			return $author_url;
		}

		$lang = sanitize_key( $lang );
		if ( '' === $lang ) {
			return $author_url;
		}

		$home = (string) home_url( '/' );
		if ( '' === $home ) {
			return $author_url;
		}

		$home = trailingslashit( $home );
		if ( 0 !== strpos( $author_url, $home ) ) {
			return $author_url;
		}

		$relative = ltrim( substr( $author_url, strlen( $home ) ), '/' );
		if ( '' === $relative ) {
			return $author_url;
		}

		$prefix = $lang . '/';
		if ( 0 === strpos( $relative, $prefix ) ) {
			return $author_url;
		}

		return $home . $prefix . $relative;
	}

	/**
	 * Get author IDs with published posts (optionally filtered by language).
	 *
	 * @return array<int, int>
	 */
	private function get_author_ids_for_language( string $lang, int $limit ): array {
		$limit = max( 1, min( self::MAX_URLS, $limit ) );

		$post_ids = $this->get_language_post_ids( $lang, $limit );
		if ( empty( $post_ids ) ) {
			return array();
		}

		$post_ids = array_values(
			array_filter(
				array_map( 'absint', $post_ids ),
				static fn( $id ) => $id > 0
			)
		);

		if ( empty( $post_ids ) ) {
			return array();
		}

		global $wpdb;

		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		$sql          = "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE ID IN ({$placeholders}) AND post_author > 0";
		$prepared     = $wpdb->prepare( $sql, $post_ids );
		$ids          = $wpdb->get_col( $prepared );
		$ids          = array_map( 'intval', is_array( $ids ) ? $ids : array() );

		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Get latest modified date for an author's posts.
	 */
	private function get_author_last_mod( int $author_id, string $lang ): string {
		$tax_query = $this->build_language_tax_query( $lang );
		if ( empty( $tax_query ) ) {
			return '';
		}

		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'author'         => $author_id,
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'has_password'   => false,
			'tax_query'      => $tax_query,
			'meta_query'     => $this->get_noindex_meta_query(),
		);

		$posts = get_posts( $args );
		if ( empty( $posts ) ) {
			return '';
		}

		$lastmod = get_post_modified_time( 'c', true, $posts[0] );

		return $lastmod ? (string) $lastmod : '';
	}

	/**
	 * Get category terms for a language (parent term = ISO2).
	 *
	 * @return array<int, \WP_Term>
	 */
	private function get_category_terms_for_language( string $lang ): array {
		$args = array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'number'     => self::MAX_URLS,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		$uncategorized_id = 0;
		$uncat_term       = get_term_by( 'slug', 'uncategorized', 'category' );
		if ( $uncat_term && ! is_wp_error( $uncat_term ) ) {
			$uncategorized_id = (int) $uncat_term->term_id;
		}

		if ( '' !== $lang ) {
			$term_ids = $this->get_language_category_ids( $lang );

			if ( $uncategorized_id > 0 && ! empty( $term_ids ) ) {
				$term_ids = array_values( array_diff( $term_ids, array( $uncategorized_id ) ) );
			}

			if ( empty( $term_ids ) ) {
				return array();
			}

			$args['include'] = $term_ids;
		} else {
			$args['parent'] = 0;
		}

		$terms = get_terms( $args );

		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Build the noindex meta query used by sitemaps.
	 *
	 * @return array<int|string, mixed>
	 */
	private function get_noindex_meta_query(): array {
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

	/**
	 * Get language data (native name) for a given ISO2 code.
	 *
	 * @return array{iso2: string, native_name: string}
	 */
	private function get_language_data( string $lang ): array {
		$languages = SitemapIndex::get_enabled_language_data();

		foreach ( $languages as $lang_data ) {
			if ( isset( $lang_data['iso2'] ) && $lang_data['iso2'] === $lang ) {
				$native = isset( $lang_data['native_name'] ) ? (string) $lang_data['native_name'] : $lang;
				return array(
					'iso2'        => $lang,
					'native_name' => $native,
				);
			}
		}

		return array(
			'iso2'        => $lang,
			'native_name' => $lang,
		);
	}

	/**
	 * Get category term IDs representing a language (including children).
	 *
	 * @return array<int, int>
	 */
	private function get_language_category_ids( string $lang ): array {
		if ( '' === $lang || ! taxonomy_exists( 'category' ) ) {
			return array();
		}

		$lang      = sanitize_key( $lang );
		$lang_data = $this->get_language_data( $lang );
		$native    = isset( $lang_data['native_name'] ) ? (string) $lang_data['native_name'] : '';

		$slugs = array();
		if ( '' !== $lang ) {
			$slugs[] = $lang;
		}
		if ( '' !== $native ) {
			$slugs[] = sanitize_title( $native );
		}
		$slugs = array_values( array_unique( array_filter( $slugs ) ) );

		$term = null;
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'category' );
			if ( $term && ! is_wp_error( $term ) ) {
				break;
			}
		}

		if ( ! $term ) {
			$names = array();
			if ( '' !== $native ) {
				$names[] = $native;
			}
			if ( '' !== $lang ) {
				$names[] = strtoupper( $lang );
				$names[] = ucfirst( $lang );
			}
			$names = array_values( array_unique( array_filter( $names ) ) );

			foreach ( $names as $name ) {
				$term = get_term_by( 'name', $name, 'category' );
				if ( $term && ! is_wp_error( $term ) ) {
					break;
				}
			}
		}

		if ( ! $term || is_wp_error( $term ) ) {
			return array();
		}

		$parent_id = (int) $term->term_id;
		$ids       = array( $parent_id );

		$children = get_terms(
			array(
				'taxonomy'   => 'category',
				'child_of'   => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => self::MAX_URLS,
			)
		);

		if ( is_array( $children ) ) {
			foreach ( $children as $cid ) {
				$ids[] = (int) $cid;
			}
		}

		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Get tag term ID representing a language.
	 */
	private function get_language_tag_id( string $lang ): int {
		if ( '' === $lang || ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}

		$lang      = sanitize_key( $lang );
		$lang_data = $this->get_language_data( $lang );
		$native    = isset( $lang_data['native_name'] ) ? (string) $lang_data['native_name'] : '';

		$slugs = array();
		if ( '' !== $lang ) {
			$slugs[] = $lang;
		}
		if ( '' !== $native ) {
			$slugs[] = sanitize_title( $native );
		}
		$slugs = array_values( array_unique( array_filter( $slugs ) ) );

		$term = null;
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'post_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				break;
			}
		}

		if ( ! $term ) {
			$names = array();
			if ( '' !== $lang ) {
				$names[] = strtoupper( $lang );
				$names[] = ucfirst( $lang );
				$names[] = $lang;
			}
			if ( '' !== $native ) {
				$names[] = $native;
			}
			$names = array_values( array_unique( array_filter( $names ) ) );

			foreach ( $names as $name ) {
				$term = get_term_by( 'name', $name, 'post_tag' );
				if ( $term && ! is_wp_error( $term ) ) {
					break;
				}
			}
		}

		return ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;
	}

	/**
	 * Build a tax_query for language markers (category/tag).
	 *
	 * @return array<int|string, mixed>
	 */
	private function build_language_tax_query( string $lang ): array {
		$clauses = array();
		$cat_ids = $this->get_language_category_ids( $lang );
		$tag_id  = $this->get_language_tag_id( $lang );

		if ( ! empty( $cat_ids ) ) {
			$clauses[] = array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => $cat_ids,
				'include_children' => false,
			);
		}

		if ( $tag_id > 0 ) {
			$clauses[] = array(
				'taxonomy'         => 'post_tag',
				'field'            => 'term_id',
				'terms'            => array( $tag_id ),
				'include_children' => false,
			);
		}

		if ( empty( $clauses ) ) {
			return array();
		}

		if ( 1 === count( $clauses ) ) {
			return array( $clauses[0] );
		}

		$tax_query = array( 'relation' => 'OR' );
		foreach ( $clauses as $clause ) {
			$tax_query[] = $clause;
		}

		return $tax_query;
	}

	/**
	 * Get post IDs for a language based on category/tag markers.
	 *
	 * @return array<int, int>
	 */
	private function get_language_post_ids( string $lang, int $limit ): array {
		$limit = max( 1, min( self::MAX_URLS, $limit ) );

		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'has_password'   => false,
			'meta_query'     => $this->get_noindex_meta_query(),
		);

		if ( '' !== $lang ) {
			$tax_query = $this->build_language_tax_query( $lang );
			if ( empty( $tax_query ) ) {
				return array();
			}
			$args['tax_query'] = $tax_query;
		}

		$ids = get_posts( $args );

		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Get tag terms for a language (based on the language tag).
	 *
	 * @return array<int, \WP_Term>
	 */
	private function get_tag_terms_for_language( string $lang ): array {
		if ( ! taxonomy_exists( 'post_tag' ) ) {
			return array();
		}

		$ids = $this->get_tag_ids_for_language( $lang, self::MAX_URLS );
		if ( empty( $ids ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'include'    => $ids,
				'hide_empty' => false,
				'number'     => self::MAX_URLS,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * Get tag IDs used by published posts (filtered by language tag).
	 *
	 * @return array<int, int>
	 */
	private function get_tag_ids_for_language( string $lang, int $limit ): array {
		$limit = max( 1, min( self::MAX_URLS, $limit ) );

		if ( ! taxonomy_exists( 'post_tag' ) ) {
			return array();
		}

		if ( '' === $lang ) {
			$ids = get_terms(
				array(
					'taxonomy'   => 'post_tag',
					'hide_empty' => false,
					'fields'     => 'ids',
					'number'     => $limit,
				)
			);

			if ( ! is_array( $ids ) ) {
				return array();
			}

			return array_slice( array_map( 'intval', $ids ), 0, $limit );
		}

		$language_tag_id = $this->get_language_tag_id( $lang );
		if ( $language_tag_id <= 0 ) {
			return array();
		}

		$post_ids = $this->get_post_ids_with_language_tag( $language_tag_id, self::MAX_URLS );
		if ( empty( $post_ids ) ) {
			return array( $language_tag_id );
		}

		$ids = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'object_ids' => $post_ids,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => $limit,
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		$ids = array_map( 'intval', $ids );

		if ( ! in_array( $language_tag_id, $ids, true ) ) {
			$ids[] = $language_tag_id;
		}

		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Get post IDs that have the language tag.
	 *
	 * @return array<int, int>
	 */
	private function get_post_ids_with_language_tag( int $tag_id, int $limit ): array {
		$limit = max( 1, min( self::MAX_URLS, $limit ) );

		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'has_password'   => false,
			'tax_query'      => array(
				array(
					'taxonomy'         => 'post_tag',
					'field'            => 'term_id',
					'terms'            => array( $tag_id ),
					'include_children' => false,
				),
			),
			'meta_query'     => $this->get_noindex_meta_query(),
		);

		$ids = get_posts( $args );

		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Whether a sitemap type is enabled in settings (empty list = all enabled).
	 */
	private function is_type_enabled( string $type ): bool {
		$enabled = $this->get_enabled_type_filter();
		if ( empty( $enabled ) ) {
			return true;
		}
		return in_array( $type, $enabled, true );
	}

	/**
	 * Get enabled sitemap type slugs from settings.
	 *
	 * @return array<int, string>
	 */
	private function get_enabled_type_filter(): array {
		$raw = get_option( 'bs_seo_sitemap_post_types', '' );
		if ( '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$result = array();
		$count  = 0;

		foreach ( $decoded as $slug ) {
			if ( $count >= self::MAX_TYPE_SLUGS ) {
				break;
			}
			++$count;

			if ( is_string( $slug ) && '' !== $slug ) {
				$result[] = sanitize_key( $slug );
			}
		}

		return array_values( array_unique( array_filter( $result ) ) );
	}

	/**
	 * Build image sitemap entries from featured image + content images.
	 */
	private function build_image_entries( WP_Post $post ): string {
		$xml    = '';
		$images = array();
		$count  = 0;

		$thumbnail_id = get_post_thumbnail_id( $post->ID );
		if ( $thumbnail_id ) {
			$thumb_url = wp_get_attachment_image_url( $thumbnail_id, 'full' );
			if ( $thumb_url ) {
				$images[] = array(
					'url'   => $thumb_url,
					'title' => get_the_title( $thumbnail_id ),
				);
			}
		}

		if ( ! empty( $post->post_content ) ) {
			$pattern = '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i';
			$matches = array();

			if ( preg_match_all( $pattern, $post->post_content, $matches ) ) {
				$max_content_imgs = self::MAX_IMAGES - count( $images );
				$img_count        = 0;
				$match_count      = count( $matches[1] );

				for ( $i = 0; $i < $match_count; $i++ ) {
					if ( $img_count >= $max_content_imgs ) {
						break;
					}
					++$img_count;

					$img_url = $matches[1][ $i ];
					if ( 0 === strpos( $img_url, 'data:' ) ) {
						continue;
					}

					$alt         = '';
					$alt_pattern = '/alt=["\']([^"\']*)["\']/';
					if ( preg_match( $alt_pattern, $matches[0][ $i ], $alt_match ) ) {
						$alt = $alt_match[1];
					}

					$images[] = array(
						'url'   => $img_url,
						'title' => $alt,
					);
				}
			}
		}

		foreach ( $images as $image ) {
			if ( $count >= self::MAX_IMAGES ) {
				break;
			}
			++$count;

			$xml .= "    <image:image>\n";
			$xml .= '      <image:loc>' . esc_url( $image['url'] ) . "</image:loc>\n";

			if ( ! empty( $image['title'] ) ) {
				$xml .= '      <image:title>' . $this->xml_escape( $image['title'] ) . "</image:title>\n";
			}

			$xml .= "    </image:image>\n";
		}

		return $xml;
	}

	/**
	 * Build hreflang alternate entries using bs_translation_group meta.
	 */
	private function build_hreflang_entries( WP_Post $post ): string {
		$xml   = '';
		$group = get_post_meta( $post->ID, 'bs_translation_group', true );
		if ( empty( $group ) ) {
			return '';
		}

		$related = get_posts(
			array(
				'post_type'      => $post->post_type,
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_ALTERNATES,
				'no_found_rows'  => true,
				'meta_key'       => 'bs_translation_group',
				'meta_value'     => $group,
			)
		);

		$alt_count = 0;

		foreach ( $related as $rel_post ) {
			if ( $alt_count >= self::MAX_ALTERNATES ) {
				break;
			}
			++$alt_count;

			$rel_lang = get_post_meta( $rel_post->ID, 'bs_language', true );
			if ( empty( $rel_lang ) ) {
				continue;
			}

			$rel_url = get_permalink( $rel_post->ID );

			$xml .= '    <xhtml:link rel="alternate" hreflang="' . esc_attr( $rel_lang ) . '"';
			$xml .= ' href="' . esc_url( $rel_url ) . '" />' . "\n";
		}

		return $xml;
	}

	/**
	 * Get the sitemap priority for a post.
	 */
	private function get_priority( WP_Post $post, ?int $front_page_id = null ): string {
		$meta = get_post_meta( $post->ID, 'bs_seo_sitemap_priority', true );
		if ( '' !== $meta ) {
			return (string) $meta;
		}

		if ( null === $front_page_id ) {
			$front_page_id = (int) get_option( 'page_on_front' );
		}

		if ( $post->ID === $front_page_id ) {
			return '1.0';
		}

		if ( 'page' === $post->post_type && 0 === (int) $post->post_parent ) {
			return '0.8';
		}

		if ( 'post' === $post->post_type ) {
			return '0.6';
		}

		return '0.5';
	}

	/**
	 * Get the changefreq value for a post.
	 */
	private function get_change_freq( WP_Post $post ): string {
		$meta = get_post_meta( $post->ID, 'bs_seo_sitemap_changefreq', true );
		if ( '' !== $meta ) {
			return (string) $meta;
		}

		$modified = strtotime( $post->post_modified_gmt );
		$now      = time();
		$diff     = $now - $modified;

		if ( $diff < 604800 ) {
			return 'daily';
		}

		if ( $diff < 2592000 ) {
			return 'weekly';
		}

		return 'monthly';
	}

	/**
	 * Get excluded post IDs from settings.
	 *
	 * @return array<int, int>
	 */
	private function get_excluded_ids(): array {
		$raw = get_option( 'bs_seo_sitemap_excluded', '' );
		if ( empty( $raw ) ) {
			return array();
		}

		$parts = explode( ',', (string) $raw );
		$ids   = array();
		$count = 0;

		foreach ( $parts as $part ) {
			if ( $count >= self::MAX_EXCLUDED_IDS ) {
				break;
			}
			++$count;

			$id = (int) trim( $part );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Escape a string for use in XML content.
	 */
	private function xml_escape( string $str ): string {
		return htmlspecialchars( $str, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Invalidate sitemap caches when a post is saved or deleted.
	 *
	 * Hook callback (save_post, delete_post). Accepts mixed because WP
	 * sometimes passes a string ID; we coerce defensively.
	 *
	 * @param int|string $post_id Post ID.
	 */
	public static function invalidate_cache( $post_id ): void {
		assert( is_int( $post_id ) || is_numeric( $post_id ), 'Post ID must be numeric' );

		$post = get_post( (int) $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		SitemapIndex::clear_cache();

		$post_type = $post->post_type;
		$lang      = get_post_meta( (int) $post_id, 'bs_language', true );

		delete_transient( 'bs_sitemap_' . $post_type );
		if ( ! empty( $lang ) ) {
			delete_transient( 'bs_sitemap_' . $post_type . '_' . $lang );
		}

		delete_transient( 'bs_sitemap_author' );
		if ( ! empty( $lang ) ) {
			delete_transient( 'bs_sitemap_author_' . $lang );
		}

		delete_transient( 'bs_sitemap_tag' );
		if ( ! empty( $lang ) ) {
			delete_transient( 'bs_sitemap_tag_' . $lang );
		}

		if ( function_exists( 'bs_get_language_manager' ) ) {
			$mgr       = bs_get_language_manager();
			$languages = $mgr->get_enabled();
			$count     = 0;

			foreach ( $languages as $l ) {
				if ( $count >= self::MAX_LANG_INVALIDATE ) {
					break;
				}
				++$count;

				delete_transient( 'bs_sitemap_' . $post_type . '_' . $l['iso2'] );
				delete_transient( 'bs_sitemap_author_' . $l['iso2'] );
				delete_transient( 'bs_sitemap_tag_' . $l['iso2'] );
			}
		}
	}

	/**
	 * Invalidate cache on post status transitions.
	 *
	 * Hook callback (transition_post_status).
	 */
	public static function invalidate_cache_on_transition( string $new_status, string $old_status, WP_Post $post ): void {
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			self::invalidate_cache( $post->ID );
		}
	}
}
