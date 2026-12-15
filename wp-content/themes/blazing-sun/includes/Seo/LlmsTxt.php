<?php
/**
 * LLMs.txt Generator
 *
 * Generates /llms.txt content map for AI crawlers.
 * Content is generated on demand via admin "Generate" button,
 * stored in an option, and served as plain text.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Seo;

class LlmsTxt {

	/** @var int Maximum pages to include. */
	const MAX_PAGES = 200;

	/** @var int Maximum posts to include. */
	const MAX_POSTS = 200;

	/** @var int Maximum categories/tags to include. */
	const MAX_TERMS = 50;

	/** @var int Maximum content excerpt length. */
	const EXCERPT_LENGTH = 160;

	/** @var string Option key for stored llms.txt content. */
	const CONTENT_OPTION = 'bs_seo_llms_content';

	/**
	 * Boot hooks.
	 *
	 * @return void
	 */
	public static function boot() {
		assert( function_exists( 'add_action' ), 'add_action must exist' );
	}

	/**
	 * Generate full llms.txt content by scanning the site.
	 *
	 * @return string Full llms.txt content.
	 */
	public static function generate() {
		assert( function_exists( 'get_bloginfo' ), 'WordPress must be loaded' );
		assert( function_exists( 'home_url' ), 'home_url must exist' );

		$lines = array();

		/* Header */
		$site_name   = get_bloginfo( 'name' );
		$description = get_bloginfo( 'description' );
		$site_url    = home_url( '/' );

		$lines[] = '# ' . $site_name;
		$lines[] = '';

		if ( '' !== $description ) {
			$lines[] = '> ' . $description;
			$lines[] = '';
		}

		$lines[] = '## Site Information';
		$lines[] = '';
		$lines[] = '- URL: ' . $site_url;
		$lines[] = '- Sitemap: ' . home_url( '/sitemap_index.xml' );
		$lines[] = '';

		/* Main pages */
		$lines[] = '## Main Pages';
		$lines[] = '';

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_PAGES,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => 'bs_seo_robots_index',
						'value'   => 'noindex',
						'compare' => '!=',
					),
					array(
						'key'     => 'bs_seo_robots_index',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		/* Prime meta cache for all pages in a single query. */
		if ( ! empty( $pages ) ) {
			$page_ids = wp_list_pluck( $pages, 'ID' );
			update_postmeta_cache( $page_ids );
		}

		$page_count = 0;

		foreach ( $pages as $page ) {
			if ( $page_count >= self::MAX_PAGES ) {
				break;
			}
			++$page_count;

			$title = $page->post_title;
			if ( '' === $title ) {
				continue;
			}

			$url  = get_permalink( $page->ID );
			$desc = self::get_item_description( $page );
			$line = '- [' . $title . '](' . $url . ')';

			if ( '' !== $desc ) {
				$line .= ': ' . $desc;
			}

			$lines[] = $line;

			$keywords = self::get_item_keywords( $page->ID );
			if ( '' !== $keywords ) {
				$lines[] = '  Keywords: ' . $keywords;
			}
		}

		$lines[] = '';

		/* Blog posts */
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_POSTS,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => 'bs_seo_robots_index',
						'value'   => 'noindex',
						'compare' => '!=',
					),
					array(
						'key'     => 'bs_seo_robots_index',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		if ( ! empty( $posts ) ) {
			$lines[] = '## Blog Posts';
			$lines[] = '';

			/* Prime meta cache for all posts in a single query. */
			$post_ids = wp_list_pluck( $posts, 'ID' );
			update_postmeta_cache( $post_ids );

			$post_count = 0;

			foreach ( $posts as $post ) {
				if ( $post_count >= self::MAX_POSTS ) {
					break;
				}
				++$post_count;

				$title = $post->post_title;
				if ( '' === $title ) {
					continue;
				}

				$url  = get_permalink( $post->ID );
				$desc = self::get_item_description( $post );
				$line = '- [' . $title . '](' . $url . ')';

				if ( '' !== $desc ) {
					$line .= ': ' . $desc;
				}

				$lines[] = $line;

				$keywords = self::get_item_keywords( $post->ID );
				if ( '' !== $keywords ) {
					$lines[] = '  Keywords: ' . $keywords;
				}
			}

			$lines[] = '';
		}

		/* Categories */
		$categories = get_categories(
			array(
				'hide_empty' => true,
				'number'     => self::MAX_TERMS,
			)
		);

		if ( ! empty( $categories ) ) {
			$lines[] = '## Categories';
			$lines[] = '';

			$cat_count = 0;

			foreach ( $categories as $cat ) {
				if ( $cat_count >= self::MAX_TERMS ) {
					break;
				}
				++$cat_count;

				$lines[] = '- [' . $cat->name . '](' . get_category_link( $cat->term_id ) . ')';
			}

			$lines[] = '';
		}

		/* Tags */
		$tags = get_tags(
			array(
				'hide_empty' => true,
				'number'     => self::MAX_TERMS,
			)
		);

		if ( ! empty( $tags ) ) {
			$lines[] = '## Tags';
			$lines[] = '';

			$tag_count = 0;

			foreach ( $tags as $tag ) {
				if ( $tag_count >= self::MAX_TERMS ) {
					break;
				}
				++$tag_count;

				$lines[] = '- [' . $tag->name . '](' . get_tag_link( $tag->term_id ) . ')';
			}

			$lines[] = '';
		}

		/* Languages */
		if ( function_exists( 'bs_get_language_manager' ) ) {
			$lang_mgr  = bs_get_language_manager();
			$languages = $lang_mgr->get_enabled();

			if ( count( $languages ) > 1 ) {
				$lines[] = '## Available Languages';
				$lines[] = '';

				$lang_count = 0;
				$max_langs  = 20;

				foreach ( $languages as $lang ) {
					if ( $lang_count >= $max_langs ) {
						break;
					}
					++$lang_count;

					$lines[] = '- ' . $lang['native_name'] . ' (' . $lang['iso2'] . ')';
				}

				$lines[] = '';
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Get the content to serve.
	 *
	 * Uses stored content from the option. Falls back to generate() if empty.
	 *
	 * @return string
	 */
	public static function get_content() {
		$stored = get_option( self::CONTENT_OPTION, '' );

		if ( '' !== $stored ) {
			return $stored;
		}

		return self::generate();
	}

	/**
	 * Get description for a page or post.
	 *
	 * Priority: SEO description meta -> content excerpt.
	 *
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	private static function get_item_description( $post ) {
		assert( $post instanceof \WP_Post, 'post must be WP_Post' );

		$seo_desc = get_post_meta( $post->ID, 'bs_seo_description', true );

		if ( is_string( $seo_desc ) && '' !== $seo_desc ) {
			return $seo_desc;
		}

		/* Fallback: generate excerpt from post content. */
		$content = isset( $post->post_content ) ? $post->post_content : '';

		if ( '' === $content ) {
			return '';
		}

		$stripped = wp_strip_all_tags( $content );
		$stripped = preg_replace( '/\s+/', ' ', $stripped );
		$stripped = trim( $stripped );

		if ( '' === $stripped ) {
			return '';
		}

		if ( mb_strlen( $stripped ) > self::EXCERPT_LENGTH ) {
			$stripped = mb_substr( $stripped, 0, self::EXCERPT_LENGTH - 3 ) . '...';
		}

		return $stripped;
	}

	/**
	 * Get keywords for a post/page from SEO meta.
	 *
	 * @param int $post_id Post ID.
	 * @return string Comma-separated keywords or empty string.
	 */
	private static function get_item_keywords( $post_id ) {
		assert( is_int( $post_id ) || is_numeric( $post_id ), 'post_id must be numeric' );

		$keywords = get_post_meta( (int) $post_id, 'bs_seo_keywords', true );

		if ( is_string( $keywords ) && '' !== $keywords ) {
			return $keywords;
		}

		return '';
	}

	/**
	 * Output the llms.txt response.
	 *
	 * @return void
	 */
	public static function serve() {
		$enabled = get_option( 'bs_seo_llms_enabled', 'on' );

		if ( 'on' !== $enabled ) {
			status_header( 404 );
			exit;
		}

		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		bs_emit_xml( self::get_content() );
		exit;
	}
}
