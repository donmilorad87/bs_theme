<?php
/**
 * Which pages a page lists as related.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

namespace BlazingSun\RelatedPages\Service;

use WP_Post;

/**
 * Every page has its own related pages, stored in one post meta: hidden, the
 * default list, or pages chosen by hand (each with an optional link text).
 *
 * Default list: the page's children; without children, the pages next to it
 * (same parent). A post lists the newest posts of its categories.
 */
final class RelatedPagesService {

	public const META = '_bs_related_pages';

	/**
	 * Longest list a page shows, chosen or default.
	 */
	public const MAX_PAGES = 24;

	private const MAX_TITLE = 150;

	/**
	 * Content types that have related pages (and can be chosen as one), as ticked in the settings.
	 *
	 * @return list<string>
	 */
	public static function post_types(): array {
		return Settings::get()['post_types'];
	}

	/**
	 * Cleans submitted or stored settings of one page.
	 *
	 * @param mixed $input Raw values: hide, custom, pages (IDs in order), titles (ID → link text).
	 * @return array{hide:bool,custom:bool,pages:list<int>,titles:array<int,string>}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$pages = array();
		foreach ( array_slice( isset( $input['pages'] ) && is_array( $input['pages'] ) ? $input['pages'] : array(), 0, 500 ) as $id ) {
			$id = is_scalar( $id ) ? absint( $id ) : 0;
			if ( $id > 0 && ! in_array( $id, $pages, true ) ) {
				$pages[] = $id;
			}
		}
		$pages = array_slice( $pages, 0, self::MAX_PAGES );

		$titles = array();
		foreach ( $pages as $id ) {
			$title = isset( $input['titles'][ $id ] ) && is_string( $input['titles'][ $id ] ) ? mb_substr( sanitize_text_field( $input['titles'][ $id ] ), 0, self::MAX_TITLE ) : '';
			if ( '' !== $title ) {
				$titles[ $id ] = $title;
			}
		}

		return array(
			'hide'   => ! empty( $input['hide'] ),
			'custom' => ! empty( $input['custom'] ),
			'pages'  => $pages,
			'titles' => $titles,
		);
	}

	/**
	 * Stored settings of one page.
	 *
	 * @param int $post_id Page.
	 * @return array{hide:bool,custom:bool,pages:list<int>,titles:array<int,string>}
	 */
	public function settings( int $post_id ): array {
		return self::sanitize( get_post_meta( $post_id, self::META, true ) );
	}

	/**
	 * The links a page shows. Empty when the page hides the list, has nothing related, or is not a content type with related pages.
	 *
	 * @param int $post_id Page.
	 * @return list<array{title:string,url:string}>
	 */
	public function pages_to_show( int $post_id ): array {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return array();
		}
		$settings = $this->settings( $post_id );
		if ( $settings['hide'] ) {
			return array();
		}

		$links = array();
		if ( $settings['custom'] ) {
			foreach ( $settings['pages'] as $id ) {
				$page = get_post( $id );
				// A chosen page that was unpublished or deleted since is left out.
				if ( $page instanceof WP_Post && 'publish' === $page->post_status && $id !== $post_id ) {
					$links[] = $this->link( $page, $settings['titles'][ $id ] ?? '' );
				}
			}
		}
		if ( array() !== $links ) {
			return $links;
		}

		foreach ( $this->default_pages( $post ) as $page ) {
			if ( $page->ID !== $post_id ) {
				$links[] = $this->link( $page, '' );
			}
		}

		return array_slice( $links, 0, self::MAX_PAGES );
	}

	/**
	 * One link.
	 *
	 * @param WP_Post $page  Related page.
	 * @param string  $title Own link text, or empty for the page's title.
	 * @return array{title:string,url:string}
	 */
	private function link( WP_Post $page, string $title ): array {
		return array(
			'title' => '' !== $title ? $title : (string) get_the_title( $page->ID ),
			'url'   => (string) get_permalink( $page->ID ),
		);
	}

	/**
	 * The list of a page that has not chosen its own.
	 *
	 * @param WP_Post $post Page.
	 * @return list<WP_Post>
	 */
	private function default_pages( WP_Post $post ): array {
		$query = array(
			'post_type'        => $post->post_type,
			'post_status'      => 'publish',
			// One more than shown: the page itself may be among them and is left out below.
			'posts_per_page'   => self::MAX_PAGES + 1,
			'suppress_filters' => false,
		);

		if ( ! is_post_type_hierarchical( $post->post_type ) ) {
			$categories = 'post' === $post->post_type ? wp_get_post_categories( $post->ID ) : array();
			if ( array() === $categories ) {
				return array();
			}

			return array_values(
				get_posts(
					$query + array(
						'category__in' => $categories,
						'orderby'      => 'date',
						'order'        => 'DESC',
					)
				)
			);
		}

		$query   += array(
			'orderby' => 'title',
			'order'   => 'ASC',
		);
		$children = get_posts( $query + array( 'post_parent' => $post->ID ) );

		return array_values( array() !== $children ? $children : get_posts( $query + array( 'post_parent' => $post->post_parent ) ) );
	}
}
