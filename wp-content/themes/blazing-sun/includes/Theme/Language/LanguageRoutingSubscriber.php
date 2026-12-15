<?php
/**
 * LanguageRoutingSubscriber — per-language URL rewrites, link filters,
 * query overrides, cookie storage, and 404/redirect logic for the
 * language-prefixed URL scheme (`/iso2/blog`, `/iso2/author/foo`,
 * `/iso2/post-slug`).
 *
 * Carved out of BlazingSun_Theme. Every public method was a WP hook
 * callback — see `get_subscribed_hooks()` for the bindings.
 *
 * @package BlazingSun\Theme\Language
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Language;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP;
use WP_Post;
use WP_Query;

final class LanguageRoutingSubscriber implements HookSubscriberInterface {

	private const MAX_LANGUAGES      = 50;
	private const MAX_AUTHORS        = 500;
	private const MAX_POSTS_FOR_SCAN = 5000;

	/** @var array{category: array<string, string>, tag: array<string, string>}|null */
	private ?array $language_slug_cache = null;

	public function get_subscribed_hooks(): array {
		return array(
			'init'              => array(
				array( 'register_author_language_rewrites' ),
				array( 'register_post_language_rewrites' ),
			),
			'admin_init'        => array(
				array( 'ensure_language_author_pages' ),
				array( 'ensure_language_blog_pages' ),
			),
			'query_vars'        => array( 'register_author_language_query_vars', 10, 1 ),
			'pre_get_posts'     => array(
				array( 'filter_author_archive_by_language', 10, 1 ),
				array( 'filter_single_post_by_language_prefix', 10, 1 ),
			),
			'author_link'       => array( 'filter_author_link_language_prefix', 10, 3 ),
			'page_link'         => array( 'filter_author_page_link_language_prefix', 10, 3 ),
			'post_link'         => array( 'filter_post_link_language_prefix', 10, 3 ),
			'parse_request'     => array( 'maybe_route_language_prefixed_post', 9, 1 ),
			'template_redirect' => array(
				array( 'maybe_store_language_cookie', 2 ),
				array( 'maybe_block_native_blog_author_pages', 4 ),
				array( 'maybe_redirect_blog_to_language', 5 ),
			),
			'the_content'       => array( 'append_author_list_for_language', 12, 1 ),
		);
	}

	public function maybe_store_language_cookie(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ! function_exists( 'bs_languages_enabled' ) || ! bs_languages_enabled() ) {
			return;
		}

		$enabled = $this->enabled_language_iso2_list();
		$prefix  = $this->request_language_prefix();

		if ( '' === $prefix && function_exists( 'get_query_var' ) ) {
			$query_lang = get_query_var( 'bs_lang' );
			if ( is_string( $query_lang ) && '' !== $query_lang ) {
				$candidate = sanitize_key( $query_lang );
				if ( in_array( $candidate, $enabled, true ) ) {
					$prefix = $candidate;
				}
			}
		}

		if ( '' === $prefix && is_page() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && 'page' === $post->post_type ) {
				$prefix = $this->language_from_page( $post, $enabled );
			}
		}

		if ( '' === $prefix ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- value was sanitized via sanitize_key above.
		if ( isset( $_COOKIE['bs_lang'] ) && wp_unslash( $_COOKIE['bs_lang'] ) === $prefix ) {
			return;
		}
		if ( \BlazingSun\Gdpr\GdprSettings::allows( 'bs_lang' ) ) {
			setcookie( 'bs_lang', $prefix, time() + 31536000, '/', '', is_ssl(), false );
		}
		$_COOKIE['bs_lang'] = $prefix;
	}

	public function maybe_block_native_blog_author_pages(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( '' !== $this->request_language_prefix() ) {
			return;
		}
		$path = $this->request_path_segment();
		if ( '' === $path || false !== strpos( $path, '/' ) ) {
			return;
		}
		if ( ! in_array( $path, array( 'blog', 'author' ), true ) ) {
			return;
		}

		$page = get_page_by_path( $path, OBJECT, 'page' );
		if ( $page instanceof WP_Post && 'page' === $page->post_type && 'publish' === $page->post_status ) {
			return;
		}

		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}
		status_header( 404 );
		nocache_headers();

		$template = get_404_template();
		if ( $template ) {
			include $template;
		} else {
			echo esc_html__( 'Not Found', 'blazing-sun' );
		}
		exit;
	}

	public function maybe_redirect_blog_to_language(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		if ( ! function_exists( 'bs_languages_enabled' ) || ! bs_languages_enabled() ) {
			return;
		}
		if ( '' !== $this->request_language_prefix() || ! is_page() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type ) {
			return;
		}
		$slug = $post->post_name;
		if ( ! in_array( $slug, array( 'blog', 'author' ), true ) ) {
			return;
		}

		$lang = $this->resolve_redirect_language();
		if ( '' === $lang ) {
			return;
		}
		$target = home_url( '/' . $lang . '/' . $slug . '/' );
		if ( ! $target ) {
			return;
		}
		wp_safe_redirect( $target, 302 );
		exit;
	}

	public function filter_author_archive_by_language( mixed $query ): void {
		if ( ! ( $query instanceof WP_Query ) ) {
			return;
		}
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_author() ) {
			return;
		}
		$lang = $this->resolve_current_language_iso2( $query );
		if ( '' === $lang ) {
			return;
		}
		$tax_query = $this->build_language_marker_tax_query( $lang );
		if ( empty( $tax_query ) ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}
		$this->merge_tax_query( $query, $tax_query );
	}

	public function register_author_language_rewrites(): void {
		foreach ( $this->enabled_language_iso2_list() as $iso2 ) {
			$safe = preg_quote( $iso2, '/' );
			add_rewrite_rule( '^' . $safe . '/author/([^/]+)/page/([0-9]+)/?$', 'index.php?author_name=$matches[1]&paged=$matches[2]&bs_lang=' . $iso2, 'top' );
			add_rewrite_rule( '^' . $safe . '/author/([^/]+)/?$', 'index.php?author_name=$matches[1]&bs_lang=' . $iso2, 'top' );
		}
	}

	public function register_post_language_rewrites(): void {
		foreach ( $this->enabled_language_iso2_list() as $iso2 ) {
			$safe = preg_quote( $iso2, '/' );
			add_rewrite_rule( '^' . $safe . '/([^/]+)/?$', 'index.php?name=$matches[1]&post_type=post&bs_lang=' . $iso2, 'top' );
		}
	}

	public function maybe_route_language_prefixed_post( mixed $wp ): mixed {
		if ( ! ( $wp instanceof WP ) || is_admin() ) {
			return $wp;
		}
		$vars = is_array( $wp->query_vars ?? null ) ? $wp->query_vars : array();
		$lang = isset( $vars['bs_lang'] ) ? sanitize_key( (string) $vars['bs_lang'] ) : '';
		$name = isset( $vars['name'] ) ? sanitize_title( (string) $vars['name'] ) : '';
		$type = $vars['post_type'] ?? '';

		if ( '' === $lang || '' === $name || ( '' !== $type && 'post' !== $type ) ) {
			return $wp;
		}
		if ( ! in_array( $lang, $this->enabled_language_iso2_list(), true ) ) {
			return $wp;
		}

		$path = $lang . '/' . $name;
		$page = get_page_by_path( $path, OBJECT, 'page' );
		if ( ! $page || is_wp_error( $page ) ) {
			return $wp;
		}
		unset( $wp->query_vars['name'], $wp->query_vars['post_type'] );
		$wp->query_vars['pagename'] = $path;
		$wp->query_vars['bs_lang']  = $lang;
		return $wp;
	}

	public function ensure_language_author_pages(): void {
		$this->ensure_per_language_pages( 'author' );
	}

	public function ensure_language_blog_pages(): void {
		$this->ensure_per_language_pages( 'blog' );
	}

	public function register_author_language_query_vars( mixed $vars ): array {
		if ( ! is_array( $vars ) ) {
			$vars = array();
		}
		if ( ! in_array( 'bs_lang', $vars, true ) ) {
			$vars[] = 'bs_lang';
		}
		return $vars;
	}

	public function filter_author_link_language_prefix( mixed $link, mixed $author_id, mixed $author_nicename ): mixed {
		$lang = $this->resolve_current_language_iso2( $GLOBALS['wp_query'] ?? null );
		if ( '' === $lang ) {
			return $link;
		}
		if ( ! in_array( $lang, $this->enabled_language_iso2_list(), true ) ) {
			return $link;
		}
		return $this->prefix_url_with_language( (string) $link, $lang );
	}

	public function filter_author_page_link_language_prefix( mixed $link, mixed $post_id, mixed $sample ): mixed {
		$lang = $this->resolve_current_language_iso2( $GLOBALS['wp_query'] ?? null );
		if ( '' === $lang ) {
			return $link;
		}
		if ( ! in_array( $lang, $this->enabled_language_iso2_list(), true ) ) {
			return $link;
		}
		$post = get_post( (int) $post_id );
		if ( ! $post || 'page' !== $post->post_type || 'author' !== $post->post_name ) {
			return $link;
		}
		return $this->prefix_url_with_language( (string) $link, $lang );
	}

	public function filter_post_link_language_prefix( mixed $link, mixed $post, mixed $leavename ): mixed {
		if ( ! ( $post instanceof WP_Post ) || 'post' !== $post->post_type ) {
			return $link;
		}
		$lang = $this->post_language_iso2( (int) $post->ID );
		if ( '' === $lang ) {
			return $link;
		}
		if ( ! in_array( $lang, $this->enabled_language_iso2_list(), true ) ) {
			return $link;
		}
		return $this->prefix_url_with_language( (string) $link, $lang );
	}

	public function filter_single_post_by_language_prefix( mixed $query ): void {
		if ( ! ( $query instanceof WP_Query ) ) {
			return;
		}
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_single() ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( is_array( $post_type ) ) {
			if ( ! in_array( 'post', $post_type, true ) ) {
				return;
			}
		} elseif ( '' !== $post_type && 'post' !== $post_type ) {
			return;
		}

		$lang = sanitize_key( (string) $query->get( 'bs_lang' ) );
		if ( '' === $lang ) {
			return;
		}
		if ( ! in_array( $lang, $this->enabled_language_iso2_list(), true ) ) {
			return;
		}

		$tax_query = $this->build_language_marker_tax_query( $lang );
		if ( empty( $tax_query ) ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}
		$this->merge_tax_query( $query, $tax_query );
	}

	public function append_author_list_for_language( mixed $content ): mixed {
		if ( ! is_string( $content ) ) {
			return $content;
		}
		if ( is_admin() || ! is_page() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || 'page' !== $post->post_type || 'author' !== $post->post_name ) {
			return $content;
		}

		$lang = '';
		if ( function_exists( 'get_query_var' ) ) {
			$query_lang = get_query_var( 'bs_lang' );
			if ( is_string( $query_lang ) && '' !== $query_lang ) {
				$lang = sanitize_key( $query_lang );
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- language filter is a read-only GET param.
		if ( '' === $lang && isset( $_GET['lang'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lang parameter.
			$lang = sanitize_key( wp_unslash( $_GET['lang'] ) );
		}

		$authors = $this->author_list_for_language( $lang );
		if ( empty( $authors ) ) {
			return $content;
		}

		$html = '<div class="bs-au"><ul class="bs-au-ls">';
		foreach ( $authors as $author ) {
			$name = (string) ( $author['name'] ?? '' );
			$url  = (string) ( $author['url'] ?? '' );
			if ( '' === $name || '' === $url ) {
				continue;
			}
			$html .= '<li class="bs-au-it"><a class="bs-au-lk" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a></li>';
		}
		$html .= '</ul></div>';

		return $content . $html;
	}

	private function request_language_prefix(): string {
		$path = $this->request_path_segment();
		if ( '' === $path ) {
			return '';
		}
		$parts     = explode( '/', $path );
		$candidate = sanitize_key( $parts[0] ?? '' );
		if ( '' === $candidate ) {
			return '';
		}
		return in_array( $candidate, $this->enabled_language_iso2_list(), true ) ? $candidate : '';
	}

	private function request_path_segment(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the request path is normalized + matched against a whitelist below.
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- normalized below.
		$path = wp_parse_url( wp_unslash( (string) $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
		if ( ! is_string( $path ) ) {
			return '';
		}
		$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( is_string( $home_path ) && '/' !== $home_path && '' !== $home_path ) {
			$home_path = '/' . trim( $home_path, '/' ) . '/';
			if ( 0 === strpos( $path, $home_path ) ) {
				$path = substr( $path, strlen( $home_path ) - 1 );
			}
		}
		return trim( $path, '/' );
	}

	/**
	 * @param array<int, string> $enabled
	 */
	private function language_from_page( WP_Post $post, array $enabled ): string {
		$parent_lang = '';
		if ( $post->post_parent ) {
			$parent = get_post( $post->post_parent );
			if ( $parent instanceof WP_Post ) {
				$candidate = sanitize_key( $parent->post_name );
				if ( '' !== $candidate && in_array( $candidate, $enabled, true ) ) {
					$parent_lang = $candidate;
				}
			}
		}
		if ( '' !== $parent_lang ) {
			return $parent_lang;
		}
		if ( in_array( $post->post_name, array( 'blog', 'author' ), true ) ) {
			return '';
		}
		$meta_lang = get_post_meta( $post->ID, 'bs_language', true );
		if ( is_string( $meta_lang ) && '' !== $meta_lang ) {
			$candidate = sanitize_key( $meta_lang );
			if ( in_array( $candidate, $enabled, true ) ) {
				return $candidate;
			}
		}
		return '';
	}

	private function resolve_redirect_language(): string {
		$enabled = $this->enabled_language_iso2_list();

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cookie value is sanitized with sanitize_key below.
		if ( isset( $_COOKIE['bs_lang'] ) ) {
			$cookie_lang = sanitize_key( wp_unslash( (string) $_COOKIE['bs_lang'] ) );
			if ( '' !== $cookie_lang && in_array( $cookie_lang, $enabled, true ) ) {
				return $cookie_lang;
			}
		}

		$referer = wp_get_referer();
		if ( $referer ) {
			$ref_path = wp_parse_url( $referer, PHP_URL_PATH );
			if ( is_string( $ref_path ) ) {
				$home_path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
				if ( is_string( $home_path ) && '/' !== $home_path && '' !== $home_path ) {
					$home_path = '/' . trim( $home_path, '/' ) . '/';
					if ( 0 === strpos( $ref_path, $home_path ) ) {
						$ref_path = substr( $ref_path, strlen( $home_path ) - 1 );
					}
				}
				$ref_path = trim( $ref_path, '/' );
				if ( '' !== $ref_path ) {
					$parts     = explode( '/', $ref_path );
					$candidate = sanitize_key( $parts[0] ?? '' );
					if ( '' !== $candidate && in_array( $candidate, $enabled, true ) ) {
						return $candidate;
					}
				}
			}
		}

		if ( function_exists( 'bs_get_current_language' ) ) {
			$lang = sanitize_key( bs_get_current_language() );
			if ( '' !== $lang ) {
				return $lang;
			}
		}
		if ( function_exists( 'bs_get_language_manager' ) ) {
			$default = bs_get_language_manager()->get_default();
			if ( is_array( $default ) && ! empty( $default['iso2'] ) ) {
				return sanitize_key( (string) $default['iso2'] );
			}
		}
		return '';
	}

	private function ensure_per_language_pages( string $slug ): void {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return;
		}
		$languages = bs_get_language_manager()->get_enabled();
		if ( empty( $languages ) ) {
			return;
		}

		$source = get_page_by_path( $slug, OBJECT, 'page' );
		if ( ! $source || is_wp_error( $source ) ) {
			return;
		}
		$template          = (string) get_post_meta( $source->ID, '_wp_page_template', true );
		$translation_group = $this->resolve_translation_group( $languages, $slug, $source );

		foreach ( $languages as $lang ) {
			if ( empty( $lang['iso2'] ) ) {
				continue;
			}
			$iso2   = sanitize_key( (string) $lang['iso2'] );
			$parent = get_page_by_path( $iso2, OBJECT, 'page' );
			if ( ! $parent || is_wp_error( $parent ) ) {
				continue;
			}

			$existing = get_page_by_path( $iso2 . '/' . $slug, OBJECT, 'page' );
			if ( $existing && ! is_wp_error( $existing ) ) {
				$this->reparent_and_tag_existing( $existing, (int) $parent->ID, $iso2, $translation_group, $template );
				continue;
			}
			$this->create_language_clone( $source, (int) $parent->ID, $slug, $iso2, $translation_group, $template );
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $languages
	 */
	private function resolve_translation_group( array $languages, string $slug, WP_Post $source ): string {
		foreach ( $languages as $lang ) {
			if ( empty( $lang['iso2'] ) ) {
				continue;
			}
			$iso2 = sanitize_key( (string) $lang['iso2'] );
			$page = get_page_by_path( $iso2 . '/' . $slug, OBJECT, 'page' );
			if ( $page && ! is_wp_error( $page ) ) {
				$group = get_post_meta( $page->ID, 'bs_translation_group', true );
				if ( is_string( $group ) && '' !== $group ) {
					return $group;
				}
			}
		}
		$group = get_post_meta( $source->ID, 'bs_translation_group', true );
		if ( is_string( $group ) && '' !== $group ) {
			return $group;
		}
		return wp_generate_uuid4();
	}

	private function reparent_and_tag_existing( WP_Post $page, int $parent_id, string $iso2, string $group, string $template ): void {
		if ( (int) $page->post_parent !== $parent_id ) {
			wp_update_post(
				array(
					'ID'          => $page->ID,
					'post_parent' => $parent_id,
				),
			);
		}
		if ( (string) get_post_meta( $page->ID, 'bs_language', true ) !== $iso2 ) {
			update_post_meta( $page->ID, 'bs_language', $iso2 );
		}
		$existing_group = get_post_meta( $page->ID, 'bs_translation_group', true );
		if ( ! is_string( $existing_group ) || '' === $existing_group ) {
			update_post_meta( $page->ID, 'bs_translation_group', $group );
		}
		if ( '' !== $template ) {
			update_post_meta( $page->ID, '_wp_page_template', $template );
		}
	}

	private function create_language_clone( WP_Post $source, int $parent_id, string $slug, string $iso2, string $group, string $template ): void {
		$new_id = wp_insert_post(
			array(
				'post_title'   => $source->post_title,
				'post_content' => $source->post_content,
				'post_excerpt' => $source->post_excerpt,
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'post_parent'  => $parent_id,
				'post_name'    => $slug,
				'menu_order'   => $source->menu_order,
				'post_author'  => $source->post_author,
			),
			true,
		);
		if ( is_wp_error( $new_id ) || 0 === $new_id ) {
			return;
		}
		update_post_meta( $new_id, 'bs_language', $iso2 );
		update_post_meta( $new_id, 'bs_translation_group', $group );
		if ( '' !== $template ) {
			update_post_meta( $new_id, '_wp_page_template', $template );
		}
	}

	private function resolve_current_language_iso2( mixed $query = null ): string {
		$lang = '';
		if ( $query instanceof WP_Query ) {
			$lang = sanitize_key( (string) $query->get( 'bs_lang' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET parameter.
		if ( '' === $lang && isset( $_GET['lang'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
			$lang = sanitize_key( wp_unslash( $_GET['lang'] ) );
		}
		if ( '' === $lang && $query instanceof WP_Query && $query->is_page() ) {
			$page_id = (int) $query->get( 'page_id' );
			if ( $page_id <= 0 && function_exists( 'get_queried_object_id' ) ) {
				$page_id = (int) get_queried_object_id();
			}
			if ( $page_id > 0 ) {
				$page_lang = get_post_meta( $page_id, 'bs_language', true );
				if ( is_string( $page_lang ) && '' !== $page_lang ) {
					$lang = sanitize_key( $page_lang );
				}
			}
		}
		if ( '' === $lang && function_exists( 'bs_get_current_language' ) ) {
			$lang = sanitize_key( bs_get_current_language() );
		}
		if ( '' === $lang ) {
			return '';
		}
		return in_array( $lang, $this->enabled_language_iso2_list(), true ) ? $lang : '';
	}

	private function prefix_url_with_language( string $url, string $lang ): string {
		$lang = sanitize_key( $lang );
		if ( '' === $url || '' === $lang ) {
			return $url;
		}
		$home = trailingslashit( home_url( '/' ) );
		if ( '' === $home || 0 !== strpos( $url, $home ) ) {
			return $url;
		}
		$relative = ltrim( substr( $url, strlen( $home ) ), '/' );
		if ( '' === $relative ) {
			return $url;
		}
		$prefix = $lang . '/';
		if ( 0 === strpos( $relative, $prefix ) ) {
			return $url;
		}
		/* Already under another language (e.g. the English "author" page is a
		 * child of the "en" page, so its link is /en/author/). Adding the
		 * current language on top would produce /sr/en/author/. */
		$first_segment = (string) strtok( $relative, '/' );
		if ( in_array( $first_segment, $this->enabled_language_iso2_list(), true ) ) {
			return $url;
		}
		return $home . $prefix . $relative;
	}

	private function post_language_iso2( int $post_id ): string {
		if ( $post_id <= 0 ) {
			return '';
		}
		$maps      = $this->language_slug_maps();
		$cat_slugs = wp_get_post_terms( $post_id, 'category', array( 'fields' => 'slugs' ) );
		if ( is_array( $cat_slugs ) ) {
			foreach ( $cat_slugs as $slug ) {
				if ( isset( $maps['category'][ $slug ] ) ) {
					return $maps['category'][ $slug ];
				}
			}
		}
		$tag_slugs = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'slugs' ) );
		if ( is_array( $tag_slugs ) ) {
			foreach ( $tag_slugs as $slug ) {
				if ( isset( $maps['tag'][ $slug ] ) ) {
					return $maps['tag'][ $slug ];
				}
			}
		}
		return '';
	}

	/**
	 * @return array{category: array<string, string>, tag: array<string, string>}
	 */
	private function language_slug_maps(): array {
		if ( null !== $this->language_slug_cache ) {
			return $this->language_slug_cache;
		}
		$cat = array();
		$tag = array();
		foreach ( $this->enabled_language_iso2_list() as $iso2 ) {
			$native   = $this->language_native_name( $iso2 );
			$cat_slug = sanitize_title( $native );
			if ( '' !== $cat_slug ) {
				$cat[ $cat_slug ] = $iso2;
			}
			if ( '' !== $iso2 ) {
				$cat[ $iso2 ]                 = $iso2;
				$tag[ sanitize_key( $iso2 ) ] = $iso2;
			}
		}
		$this->language_slug_cache = array(
			'category' => $cat,
			'tag'      => $tag,
		);
		return $this->language_slug_cache;
	}

	/**
	 * @return array<int, array{id:int,name:string,url:string}>
	 */
	private function author_list_for_language( string $lang ): array {
		$author_ids = $this->author_ids_for_language_markers( $lang );
		if ( empty( $author_ids ) ) {
			return array();
		}
		$items = array();
		foreach ( $author_ids as $author_id ) {
			$user = get_userdata( $author_id );
			if ( ! $user ) {
				continue;
			}
			$name = (string) $user->display_name;
			$url  = get_author_posts_url( $author_id );
			if ( '' === $name || '' === $url ) {
				continue;
			}
			if ( '' !== $lang ) {
				$url = $this->prefix_url_with_language( $url, $lang );
			}
			$items[] = array(
				'id'   => (int) $author_id,
				'name' => $name,
				'url'  => $url,
			);
		}
		usort(
			$items,
			static fn( array $a, array $b ): int => strcasecmp( (string) $a['name'], (string) $b['name'] ),
		);
		return $items;
	}

	/**
	 * @return array<int, int>
	 */
	private function author_ids_for_language_markers( string $lang ): array {
		$args = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'posts_per_page' => self::MAX_POSTS_FOR_SCAN,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
			'fields'         => 'ids',
			'has_password'   => false,
		);
		if ( '' !== $lang ) {
			$tax_query = $this->build_language_marker_tax_query( $lang );
			if ( empty( $tax_query ) ) {
				return array();
			}
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded, front-end language filter.
		}

		$post_ids = get_posts( $args );
		if ( ! is_array( $post_ids ) ) {
			return array();
		}
		$post_ids = array_values( array_filter( array_map( 'absint', $post_ids ), static fn( int $id ): bool => $id > 0 ) );
		if ( empty( $post_ids ) ) {
			return array();
		}

		/** @var \wpdb $wpdb */
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		$ids          = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded distinct-author scan.
			$wpdb->prepare( "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE ID IN ({$placeholders}) AND post_author > 0", $post_ids ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- {$placeholders} is a literal list of %d tokens.
		);
		$ids          = array_map( 'intval', is_array( $ids ) ? $ids : array() );
		return array_slice( $ids, 0, self::MAX_AUTHORS );
	}

	/**
	 * @return array<int, string>
	 */
	private function enabled_language_iso2_list(): array {
		if ( function_exists( 'bs_languages_enabled' ) && ! bs_languages_enabled() ) {
			return array();
		}
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return array( 'en' );
		}
		$list  = array();
		$count = 0;
		foreach ( bs_get_language_manager()->get_enabled() as $lang ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			if ( ! empty( $lang['iso2'] ) ) {
				$list[] = sanitize_key( (string) $lang['iso2'] );
			}
		}
		$list = array_values( array_unique( array_filter( $list ) ) );
		return empty( $list ) ? array( 'en' ) : $list;
	}

	private function language_native_name( string $lang ): string {
		if ( ! function_exists( 'bs_get_language_manager' ) ) {
			return 'en' === $lang ? 'English' : $lang;
		}
		$count = 0;
		foreach ( bs_get_language_manager()->get_enabled() as $item ) {
			if ( $count >= self::MAX_LANGUAGES ) {
				break;
			}
			++$count;
			if ( isset( $item['iso2'] ) && $item['iso2'] === $lang && ! empty( $item['native_name'] ) ) {
				return (string) $item['native_name'];
			}
		}
		return 'en' === $lang ? 'English' : $lang;
	}

	/**
	 * @return array<int|string, mixed>
	 */
	private function build_language_marker_tax_query( string $lang ): array {
		$clauses = array();
		$cat_ids = $this->language_category_ids( $lang );
		$tag_id  = $this->language_tag_id( $lang );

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
		return array_merge( array( 'relation' => 'OR' ), $clauses );
	}

	/**
	 * @return array<int, int>
	 */
	private function language_category_ids( string $lang ): array {
		if ( '' === $lang || ! taxonomy_exists( 'category' ) ) {
			return array();
		}
		$native = $this->language_native_name( $lang );
		$slugs  = array_values( array_unique( array_filter( array( $lang, sanitize_title( $native ) ) ) ) );

		$term = null;
		foreach ( $slugs as $slug ) {
			$found = get_term_by( 'slug', $slug, 'category' );
			if ( $found && ! is_wp_error( $found ) ) {
				$term = $found;
				break;
			}
		}
		if ( ! $term ) {
			$names = array_values( array_unique( array_filter( array( $native, strtoupper( $lang ), ucfirst( $lang ) ) ) ) );
			foreach ( $names as $name ) {
				$found = get_term_by( 'name', $name, 'category' );
				if ( $found && ! is_wp_error( $found ) ) {
					$term = $found;
					break;
				}
			}
		}
		if ( ! $term || is_wp_error( $term ) ) {
			return array();
		}

		$parent_id = (int) $term->term_id;
		$ids       = array( $parent_id );
		$children  = get_terms(
			array(
				'taxonomy'   => 'category',
				'child_of'   => $parent_id,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 500,
			),
		);
		if ( is_array( $children ) ) {
			foreach ( $children as $cid ) {
				$ids[] = (int) $cid;
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	private function language_tag_id( string $lang ): int {
		if ( '' === $lang || ! taxonomy_exists( 'post_tag' ) ) {
			return 0;
		}
		$native = $this->language_native_name( $lang );
		$slugs  = array_values( array_unique( array_filter( array( $lang, sanitize_title( $native ) ) ) ) );

		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'post_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				return (int) $term->term_id;
			}
		}
		$names = array_values( array_unique( array_filter( array( strtoupper( $lang ), ucfirst( $lang ), $lang, $native ) ) ) );
		foreach ( $names as $name ) {
			$term = get_term_by( 'name', $name, 'post_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

	/**
	 * @param array<int|string, mixed> $tax_query
	 */
	private function merge_tax_query( WP_Query $query, array $tax_query ): void {
		$existing = $query->get( 'tax_query' );
		if ( ! empty( $existing ) ) {
			$combined   = array( 'relation' => 'AND' );
			$combined[] = $existing;
			$combined[] = $tax_query;
			$query->set( 'tax_query', $combined );
			return;
		}
		$query->set( 'tax_query', $tax_query );
	}
}
