<?php
/**
 * BlogControlSubscriber — disables every blog surface (template, admin
 * menus, admin bar, REST endpoints) and closes comments when the theme's
 * `bs_blog_enabled` / `bs_blog_comments_disabled` flags are off.
 *
 * Extracted from BlazingSun_Theme god class. Each method was a callback
 * on a specific WordPress hook with a specific priority — the
 * `get_subscribed_hooks()` map below preserves those bindings exactly.
 *
 * @package BlazingSun\Theme\Blog
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Blog;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Admin_Bar;
use WP_Post;
use WP_Query;

final class BlogControlSubscriber implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		return array(
			'template_include'    => array( 'maybe_override_blog_template', 99 ),
			'admin_menu'          => array( 'maybe_hide_blog_admin_menus', 99 ),
			'admin_init'          => array( 'maybe_block_blog_admin_pages' ),
			'admin_bar_menu'      => array( 'maybe_remove_blog_admin_bar_nodes', 999, 1 ),
			'init'                => array( 'maybe_disable_blog_comments', 1 ),
			'comments_open'       => array( 'filter_blog_comments_open', 20, 2 ),
			'pings_open'          => array( 'filter_blog_comments_open', 20, 2 ),
			'comments_array'      => array( 'filter_blog_comments_array', 10, 2 ),
			'pre_comment_on_post' => array( 'block_blog_comment_submission', 0 ),
			'rest_endpoints'      => array( 'filter_comment_rest_endpoints', 20, 1 ),
		);
	}

	public function maybe_override_blog_template( mixed $template ): mixed {
		if ( ! function_exists( 'bs_blog_enabled' ) || bs_blog_enabled() ) {
			return $template;
		}
		if ( $this->is_blog_request() ) {
			$disabled = locate_template( 'blog-disabled.php' );
			if ( '' !== $disabled ) {
				return $disabled;
			}
		}
		return $template;
	}

	public function maybe_hide_blog_admin_menus(): void {
		if ( ! function_exists( 'bs_blog_enabled' ) || bs_blog_enabled() ) {
			return;
		}
		remove_menu_page( 'edit.php' );
		remove_submenu_page( 'edit.php', 'edit-tags.php?taxonomy=category' );
		remove_submenu_page( 'edit.php', 'edit-tags.php?taxonomy=post_tag' );
		remove_menu_page( 'edit-comments.php' );
	}

	public function maybe_block_blog_admin_pages(): void {
		if ( ! function_exists( 'bs_blog_enabled' ) || bs_blog_enabled() || ! is_admin() ) {
			return;
		}

		global $pagenow;
		$blocked = array( 'edit.php', 'post-new.php', 'post.php', 'edit-tags.php', 'edit-comments.php' );
		if ( ! in_array( $pagenow, $blocked, true ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only admin URL param inspection.
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$taxonomy  = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		$post_id   = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$block = false;
		if ( 'edit.php' === $pagenow || 'post-new.php' === $pagenow ) {
			$block = '' === $post_type || 'post' === $post_type;
		} elseif ( 'post.php' === $pagenow && $post_id > 0 ) {
			$post  = get_post( $post_id );
			$block = $post instanceof WP_Post && 'post' === $post->post_type;
		} elseif ( 'edit-tags.php' === $pagenow ) {
			$block = in_array( $taxonomy, array( 'category', 'post_tag' ), true );
		} elseif ( 'edit-comments.php' === $pagenow ) {
			$block = true;
		}

		if ( $block ) {
			wp_safe_redirect( admin_url() );
			exit;
		}
	}

	public function maybe_remove_blog_admin_bar_nodes( mixed $wp_admin_bar ): void {
		if ( ! function_exists( 'bs_blog_enabled' ) || bs_blog_enabled() ) {
			return;
		}
		if ( ! ( $wp_admin_bar instanceof WP_Admin_Bar ) ) {
			return;
		}
		$wp_admin_bar->remove_node( 'new-post' );
		$wp_admin_bar->remove_node( 'comments' );
	}

	public function maybe_disable_blog_comments(): void {
		if ( ! function_exists( 'bs_blog_comments_disabled' ) || ! bs_blog_comments_disabled() ) {
			return;
		}
		remove_post_type_support( 'post', 'comments' );
		remove_post_type_support( 'post', 'trackbacks' );
	}

	public function filter_blog_comments_open( mixed $open, mixed $post_id ): mixed {
		if ( ! function_exists( 'bs_blog_comments_disabled' ) || ! bs_blog_comments_disabled() ) {
			return $open;
		}
		$post = $post_id ? get_post( (int) $post_id ) : null;
		if ( $post instanceof WP_Post && 'post' !== $post->post_type ) {
			return $open;
		}
		return false;
	}

	public function filter_blog_comments_array( mixed $comments, mixed $post_id ): mixed {
		if ( ! function_exists( 'bs_blog_comments_disabled' ) || ! bs_blog_comments_disabled() ) {
			return $comments;
		}
		$post = $post_id ? get_post( (int) $post_id ) : null;
		if ( $post instanceof WP_Post && 'post' !== $post->post_type ) {
			return $comments;
		}
		return array();
	}

	public function block_blog_comment_submission( mixed $post_id ): void {
		if ( ! function_exists( 'bs_blog_comments_disabled' ) || ! bs_blog_comments_disabled() ) {
			return;
		}
		$post = $post_id ? get_post( (int) $post_id ) : null;
		if ( $post instanceof WP_Post && 'post' !== $post->post_type ) {
			return;
		}
		wp_die(
			esc_html__( 'Comments are disabled.', 'blazing-sun' ),
			'',
			array( 'response' => 403 ),
		);
	}

	public function filter_comment_rest_endpoints( mixed $endpoints ): mixed {
		if ( ! function_exists( 'bs_blog_comments_disabled' ) || ! bs_blog_comments_disabled() ) {
			return $endpoints;
		}
		if ( ! is_array( $endpoints ) ) {
			return $endpoints;
		}
		foreach ( $endpoints as $route => $handlers ) {
			if ( 0 === strpos( (string) $route, '/wp/v2/comments' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	private function is_blog_request(): bool {
		if ( is_home() || is_post_type_archive( 'post' ) || is_author() || is_category() || is_tag() || is_date() || is_singular( 'post' ) ) {
			return true;
		}
		if ( is_page() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && 'page' === $post->post_type ) {
				if ( in_array( $post->post_name, array( 'blog', 'author' ), true ) ) {
					return true;
				}
				$template = get_post_meta( $post->ID, '_wp_page_template', true );
				if ( 'page-blog.php' === $template ) {
					return true;
				}
			}
		}
		return false;
	}
}
