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

function bs_blog_comments_enabled(): bool {
	return Blog::comments_enabled();
}

function bs_blog_get_current_language_iso2(): string {
	return Blog::current_language_iso2();
}

function bs_blog_get_language_native_name( string $lang ): string {
	return Blog::language_native_name( $lang );
}

/**
 * @return array<int, int>
 */
function bs_blog_get_language_category_ids( string $lang ): array {
	return Blog::language_category_ids( $lang );
}

function bs_blog_get_language_tag_id( string $lang ): int {
	return Blog::language_tag_id( $lang );
}

/**
 * @return array<int|string, mixed>
 */
function bs_blog_build_language_tax_query( string $lang ): array {
	return Blog::build_language_tax_query( $lang );
}

/**
 * @param array<int, mixed> $ids
 * @return array<int, int>
 */
function bs_blog_normalize_term_ids( array $ids ): array {
	return Blog::normalize_term_ids( $ids );
}

/**
 * @param array<int, int> $category_ids
 * @param array<int, int> $tag_ids
 */
function bs_blog_get_posts_query( string $lang, int $fixed_category_id, array $category_ids, array $tag_ids, int $per_page, int $page ): WP_Query {
	return Blog::get_posts_query( $lang, $fixed_category_id, $category_ids, $tag_ids, $per_page, $page );
}

/**
 * @return array<int, int>
 */
function bs_blog_get_filter_post_ids( string $lang, int $fixed_category_id ): array {
	return Blog::filter_post_ids( $lang, $fixed_category_id );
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
