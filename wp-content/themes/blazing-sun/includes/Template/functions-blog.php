<?php
/**
 * Blog — global wrapper functions.
 *
 * Thin BC shims that delegate to BlazingSun\Template\Blog. The real
 * logic lives in the Blog class so it stays autoloaded, testable,
 * and consistent with the rest of the OOP layer. Kept around because
 * blog-filter blocks, page-blog templates, and template parts call
 * these directly.
 *
 * @package BlazingSun
 */

use BlazingSun\Template\Blog;

function bs_blog_enabled(): bool {
	return Blog::enabled();
}

function bs_blog_comments_disabled(): bool {
	return Blog::comments_disabled();
}

function bs_blog_get_current_language_iso2(): string {
	return Blog::current_language_iso2();
}

/**
 * @param array<int, int> $category_ids
 * @param array<int, int> $tag_ids
 */
function bs_blog_get_posts_query( string $lang, int $fixed_category_id, array $category_ids, array $tag_ids, int $per_page, int $page ): WP_Query {
	return Blog::get_posts_query( $lang, $fixed_category_id, $category_ids, $tag_ids, $per_page, $page );
}

function bs_blog_render_posts_html( WP_Query $query ): string {
	return Blog::render_posts_html( $query );
}

function bs_blog_render_pagination_html( int $current, int $total ): string {
	return Blog::render_pagination_html( $current, $total );
}

/**
 * @param array{per_page?: int, fixed_category_id?: int, show_categories?: bool} $args
 */
function bs_blog_render_block( array $args ): string {
	return Blog::render_block( $args );
}
