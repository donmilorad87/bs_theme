<?php
/**
 * Sidebar helpers trait.
 *
 * Works out, for the current request, which sidebars show and what is in
 * them (LayoutRules decides; this reads WordPress). Used by the block
 * templates (block "BS Sidebar") and the PHP templates (header.php,
 * footer.php) alike, so every page gets the same layout.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Sidebar;

use WP_Post;

trait SidebarHelpers {

	/** @var array<int, array> Parsed blocks cache keyed by post ID. */
	private array $parsed_blocks_cache = array();

	/** Maximum top-level blocks scanned when looking for sidebar-content. */
	private const MAX_SCAN_BLOCKS = 200;

	/** Maximum inner blocks rendered inside a sidebar-content block. */
	private const MAX_INNER_BLOCKS = 100;

	/**
	 * Get parsed blocks for a post, cached per request.
	 */
	private function get_parsed_blocks( WP_Post $post ): array {
		$post_id = (int) $post->ID;

		if ( ! isset( $this->parsed_blocks_cache[ $post_id ] ) ) {
			$this->parsed_blocks_cache[ $post_id ] = parse_blocks( $post->post_content );
		}

		return $this->parsed_blocks_cache[ $post_id ];
	}

	/**
	 * The page's first blazing-sun/sidebar-content block for a side, or null.
	 */
	private function content_block( string $position ): ?array {
		$post_id = $this->resolve_post_id();
		$post    = $post_id > 0 ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		$blocks = array_slice( $this->get_parsed_blocks( $post ), 0, self::MAX_SCAN_BLOCKS );
		foreach ( $blocks as $block ) {
			if ( 'blazing-sun/sidebar-content' === ( $block['blockName'] ?? '' ) && ( $block['attrs']['position'] ?? 'left' ) === $position ) {
				return $block;
			}
		}

		return null;
	}

	/**
	 * Resolve the post ID whose page settings apply.
	 *
	 * Works for singular pages/posts, static front pages, and the
	 * blog posts page. Returns 0 when no page context is available.
	 */
	public function resolve_post_id(): int {
		if ( is_singular() ) {
			$post_id = get_the_ID();
			return $post_id ? (int) $post_id : 0;
		}

		if ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
			return (int) get_option( 'page_on_front' );
		}

		if ( is_home() && 'page' === get_option( 'show_on_front' ) ) {
			return (int) get_option( 'page_for_posts' );
		}

		return 0;
	}

	/**
	 * One page setting (bs_layout_*) of the current page, '' when there is none.
	 */
	private function page_setting( string $key ): string {
		$post_id = $this->resolve_post_id();

		return $post_id > 0 ? (string) get_post_meta( $post_id, $key, true ) : '';
	}

	/**
	 * Page type of the current request (see LayoutRules::TYPES).
	 */
	public function page_type(): string {
		$product = 'bs_product';

		return LayoutRules::page_type(
			array(
				'store_path'    => (string) get_query_var( 'bs_store_path' ),
				'store_private' => defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE,
				'not_found'     => is_404(),
				'search'        => is_search(),
				'shop'          => is_singular( $product ) || is_post_type_archive( $product ) || is_tax( 'bs_product_cat' ),
				'page'          => is_page() || ( is_front_page() && 'page' === get_option( 'show_on_front' ) ),
				'template'      => (string) get_page_template_slug( $this->resolve_post_id() ),
				'singular'      => is_singular(),
				'archive'       => is_home() || is_archive(),
			)
		);
	}

	public function full_width(): bool {
		return 'on' === $this->page_setting( 'bs_layout_full_width' );
	}

	/**
	 * Whether the sidebar of a side shows on the current page (it may still be empty).
	 */
	public function visible( string $position ): bool {
		return LayoutRules::visible(
			LayoutSettings::side( $position ),
			$this->page_type(),
			$this->page_setting( 'bs_layout_' . $position ),
			$this->full_width()
		);
	}

	/**
	 * Rendered content of a side's sidebar, '' when it does not show.
	 *
	 * The page's own content ("BS Sidebar Content" block) when the page asks for it,
	 * else the global sidebar, else $fallback (what the block template puts there).
	 */
	public function content( string $position, string $fallback = '' ): string {
		if ( ! $this->visible( $position ) ) {
			return '';
		}

		if ( 'page' === $this->page_setting( 'bs_layout_' . $position . '_content' ) ) {
			return $this->extract_content( $position );
		}

		$global = GlobalSidebars::content( $position );

		return '' !== $global ? $global : trim( $fallback );
	}

	/**
	 * Rendered inner blocks of the page's "BS Sidebar Content" block for a side.
	 */
	public function extract_content( string $position ): string {
		$block  = $this->content_block( $position );
		$output = '';
		foreach ( array_slice( $block['innerBlocks'] ?? array(), 0, self::MAX_INNER_BLOCKS ) as $inner ) {
			$output .= render_block( $inner );
		}

		return trim( $output );
	}

	/**
	 * Accessible name of a side's sidebar.
	 */
	public function label( string $position ): string {
		return 'left' === $position ? __( 'Left sidebar', 'blazing-sun' ) : __( 'Right sidebar', 'blazing-sun' );
	}

	/**
	 * Print a side's sidebar in a PHP template (nothing when it is empty).
	 */
	public function render( string $position ): void {
		$content = $this->content( $position );
		if ( '' === $content ) {
			return;
		}

		echo '<aside class="bs-sb bs-sb--' . esc_attr( $position ) . '" aria-label="' . esc_attr( $this->label( $position ) ) . '">' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks, the same trust as the post content of a page.
		echo $content;
		echo "\n</aside>\n";
	}

	/**
	 * CSS classes of the layout wrapper in the PHP templates (header.php).
	 */
	public function layout_classes(): string {
		return 'bs-c bs-ly';
	}

	/**
	 * Body classes of the layout: full-width page, sticky sidebars.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function body_classes( array $classes ): array {
		if ( $this->full_width() ) {
			$classes[] = 'bs-layout-full';
		}
		if ( LayoutSettings::sticky() ) {
			$classes[] = 'bs-sb-sticky';
		}

		return $classes;
	}
}
