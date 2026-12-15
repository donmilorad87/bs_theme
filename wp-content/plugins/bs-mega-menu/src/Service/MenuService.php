<?php
/**
 * Menu business logic.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

namespace BlazingSun\MegaMenu\Service;

use BlazingSun\MegaMenu\Model\MenuItem;
use BlazingSun\MegaMenu\Model\NodeType;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the messages travel as JSON and the builder shows them with textContent; escaping here would show "&quot;" to the editor.

/**
 * Validates and saves the whole menu at once, and builds the tree the
 * builder and the block show.
 *
 * A tree node is: id, type, label, url, icon, badge, viewAll, children.
 */
final class MenuService {

	public const MAX_ITEMS = 300;

	private const CACHE_GROUP = 'bs_mega_menu';
	private const CACHE_KEY   = 'tree';

	/**
	 * Constructor.
	 *
	 * @param IconLibrary $icons Icons a category may use.
	 */
	public function __construct( private readonly IconLibrary $icons ) {}

	/**
	 * The saved menu as a tree.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function tree(): array {
		$cached = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$tree = $this->build_tree( MenuItem::find_all() );
		wp_cache_set( self::CACHE_KEY, $tree, self::CACHE_GROUP );

		return $tree;
	}

	/**
	 * The saved menu with the page being viewed marked: every node gets
	 * "active" (the item itself, or a category/group that contains it).
	 *
	 * @param string $current_url URL or path of the page being viewed.
	 * @return array<int,array<string,mixed>>
	 */
	public function tree_for_page( string $current_url ): array {
		return $this->mark_active( $this->tree(), $this->normalize_path( $current_url ) );
	}

	/**
	 * Replaces the stored menu with the given tree: updates items that kept
	 * their id, inserts new ones and deletes the rest, all or nothing.
	 *
	 * @param array<int,mixed> $tree Tree from the builder.
	 * @return array<int,array<string,mixed>> The menu as saved (new items now have ids).
	 * @throws InvalidArgumentException When the tree breaks a rule (message is safe to show).
	 * @throws RuntimeException         When the database rejected the save.
	 */
	public function save_tree( array $tree ): array {
		$nodes    = $this->normalize_tree( $tree );
		$existing = array();
		foreach ( MenuItem::find_all() as $item ) {
			$existing[ $item->get_id() ] = $item;
		}

		MenuItem::transaction( 'START TRANSACTION' );
		try {
			$saved_ids = array();
			foreach ( $nodes as $index => $node ) {
				$item = $existing[ $node['id'] ] ?? new MenuItem();
				$item->set_parent_id( null === $node['parent_index'] ? null : $saved_ids[ $node['parent_index'] ] );
				$item->set_node_type( $node['node_type'] );
				$item->set_label( $node['label'] );
				$item->set_url( $node['url'] );
				$item->set_icon_key( $node['icon_key'] );
				$item->set_badge_text( $node['badge_text'] );
				$item->set_view_all_text( $node['view_all_text'] );
				$item->set_sort_order( $node['sort_order'] );
				if ( ! $item->save() ) {
					throw new RuntimeException( 'Could not save a menu item.' );
				}
				$saved_ids[ $index ] = $item->get_id();
			}
			if ( ! MenuItem::delete_ids( array_diff( array_keys( $existing ), $saved_ids ) ) ) {
				throw new RuntimeException( 'Could not delete removed menu items.' );
			}
			MenuItem::transaction( 'COMMIT' );
		} catch ( Throwable $error ) {
			MenuItem::transaction( 'ROLLBACK' );
			throw $error;
		}

		wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
		$this->purge_page_cache();

		return $this->tree();
	}

	/**
	 * Checks and cleans a tree from the builder and flattens it, parents
	 * before children. parent_index points into the returned list.
	 *
	 * @param array<int,mixed> $tree Tree from the builder.
	 * @return array<int,array{id:int,parent_index:int|null,node_type:string,label:string,url:string,icon_key:string,badge_text:string,view_all_text:string,sort_order:int}>
	 * @throws InvalidArgumentException When the tree breaks a rule.
	 */
	public function normalize_tree( array $tree ): array {
		$nodes    = array();
		$seen_ids = array();
		$queue    = array();
		foreach ( array_values( $tree ) as $position => $raw ) {
			$queue[] = array( $raw, null, null, $position );
		}

		// Breadth-first, so a parent is always in $nodes before its children. Bounded by MAX_ITEMS.
		for ( $cursor = 0; $cursor < count( $queue ); $cursor++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall, Squiz.PHP.DisallowSizeFunctionsInLoops -- the queue grows inside the loop.
			if ( $cursor >= self::MAX_ITEMS ) {
				/* translators: %d: maximum number of menu items. */
				throw new InvalidArgumentException( sprintf( __( 'The menu can hold at most %d items.', 'bs-mega-menu' ), self::MAX_ITEMS ) );
			}
			list( $raw, $parent_index, $parent_type, $position ) = $queue[ $cursor ];

			$node = $this->normalize_node( is_array( $raw ) ? $raw : array(), $parent_type );
			if ( isset( $seen_ids[ $node['id'] ] ) ) {
				// The same id twice means a copy: the second one becomes a new item.
				$node['id'] = 0;
			}
			$seen_ids[ $node['id'] ] = true;
			$nodes[ $cursor ]        = array(
				'parent_index' => $parent_index,
				'sort_order'   => $position,
			) + $node;

			$children = is_array( $raw ) && isset( $raw['children'] ) && is_array( $raw['children'] ) ? array_values( $raw['children'] ) : array();
			foreach ( $children as $child_position => $child ) {
				$queue[] = array( $child, $cursor, $node['node_type'], $child_position );
			}
		}

		return $nodes;
	}

	/**
	 * Nests a flat list of items into a tree; siblings keep the order of the
	 * list. Items whose parent is missing are left out.
	 *
	 * @param MenuItem[] $items Items, siblings in menu order.
	 * @return array<int,array<string,mixed>>
	 */
	public function build_tree( array $items ): array {
		$children = array();
		foreach ( $items as $item ) {
			$children[ $item->get_parent_id() ?? 0 ][] = array(
				'id'       => $item->get_id(),
				'type'     => $item->get_node_type(),
				'label'    => $item->get_label(),
				'url'      => $item->get_url(),
				'icon'     => $item->get_icon_key(),
				'badge'    => $item->get_badge_text(),
				'viewAll'  => $item->get_view_all_text(),
				'children' => array(),
			);
		}

		// The menu is at most three levels deep, so two nested passes attach everything.
		$tree = $children[0] ?? array();
		foreach ( $tree as &$category ) {
			$category['children'] = $children[ $category['id'] ] ?? array();
			foreach ( $category['children'] as &$child ) {
				$child['children'] = $children[ $child['id'] ] ?? array();
			}
			unset( $child );
		}
		unset( $category );

		return $tree;
	}

	/**
	 * Adds "active" to every node of a tree.
	 *
	 * @param array<int,array<string,mixed>> $tree         Tree.
	 * @param string                         $current_path Normalised path of the page being viewed.
	 * @return array<int,array<string,mixed>>
	 */
	public function mark_active( array $tree, string $current_path ): array {
		foreach ( $tree as &$category ) {
			$category['active'] = $this->is_current( $category, $current_path );
			foreach ( $category['children'] as &$child ) {
				$child['active'] = $this->is_current( $child, $current_path );
				foreach ( $child['children'] as &$link ) {
					$link['active']  = $this->is_current( $link, $current_path );
					$child['active'] = $child['active'] || $link['active'];
				}
				unset( $link );
				$category['active'] = $category['active'] || $child['active'];
			}
			unset( $child );
		}
		unset( $category );

		return $tree;
	}

	/**
	 * Path of a URL without host, query or trailing slash; '/' for the home page.
	 *
	 * @param string $url URL or path.
	 */
	public function normalize_path( string $url ): string {
		$path = (string) preg_replace( '/[?#].*$/', '', $url );
		$path = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://[^/]+#i', '', $path );

		return '/' . trim( rawurldecode( $path ), '/' );
	}

	/**
	 * Posts, pages and terms whose title matches, for the URL field in the builder.
	 *
	 * @param string $query What the editor typed.
	 * @return array<int,array{title:string,url:string}>
	 */
	public function search_content( string $query ): array {
		$query = trim( $query );
		if ( mb_strlen( $query ) < 2 ) {
			return array();
		}

		$results = array();
		$posts   = get_posts(
			array(
				's'                => $query,
				'post_type'        => get_post_types( array( 'public' => true ) ),
				'post_status'      => 'publish',
				'posts_per_page'   => 8,
				'suppress_filters' => false,
			)
		);
		foreach ( $posts as $post ) {
			$results[] = array(
				'title' => get_the_title( $post ),
				'url'   => wp_make_link_relative( (string) get_permalink( $post ) ),
			);
		}

		$terms = get_terms(
			array(
				'taxonomy'   => get_taxonomies( array( 'public' => true ) ),
				'search'     => $query,
				'number'     => 5,
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$link = get_term_link( $term );
			if ( is_string( $link ) ) {
				$results[] = array(
					'title' => $term->name,
					'url'   => wp_make_link_relative( $link ),
				);
			}
		}

		return $results;
	}

	/**
	 * Cleans one node from the builder (without its children).
	 *
	 * @param array<string,mixed> $raw         Node as sent.
	 * @param string|null         $parent_type Type of its parent, null at the top level.
	 * @return array{id:int,node_type:string,label:string,url:string,icon_key:string,badge_text:string,view_all_text:string}
	 * @throws InvalidArgumentException When the node breaks a rule.
	 */
	private function normalize_node( array $raw, ?string $parent_type ): array {
		$type = is_string( $raw['type'] ?? null ) ? $raw['type'] : '';
		if ( ! NodeType::can_nest( $parent_type, $type ) ) {
			throw new InvalidArgumentException( __( 'A menu item is in a place where its type is not allowed.', 'bs-mega-menu' ) );
		}
		$label = $this->text( $raw['label'] ?? '', 255 );
		if ( '' === $label ) {
			throw new InvalidArgumentException( __( 'Every menu item needs a label.', 'bs-mega-menu' ) );
		}
		if ( NodeType::LINK === $type && ! empty( $raw['children'] ) ) {
			throw new InvalidArgumentException( __( 'A link cannot contain other items.', 'bs-mega-menu' ) );
		}

		$is_category = NodeType::CATEGORY === $type;
		$url         = NodeType::GROUP === $type ? '' : $this->url( $raw['url'] ?? '', $label );
		if ( NodeType::LINK === $type && '' === $url ) {
			/* translators: %s: menu item label. */
			throw new InvalidArgumentException( sprintf( __( 'The link "%s" needs a URL.', 'bs-mega-menu' ), $label ) );
		}
		$icon = $is_category && is_string( $raw['icon'] ?? null ) && $this->icons->is_valid( $raw['icon'] ) ? $raw['icon'] : '';

		return array(
			'id'            => is_numeric( $raw['id'] ?? null ) ? max( 0, (int) $raw['id'] ) : 0,
			'node_type'     => $type,
			'label'         => $label,
			'url'           => $url,
			'icon_key'      => $icon,
			'badge_text'    => NodeType::GROUP === $type ? '' : $this->text( $raw['badge'] ?? '', 100 ),
			'view_all_text' => $is_category ? $this->text( $raw['viewAll'] ?? '', 255 ) : '',
		);
	}

	/**
	 * Plain single-line text cut to a length.
	 *
	 * @param mixed $value      Raw value.
	 * @param int   $max_length Maximum number of characters.
	 */
	private function text( mixed $value, int $max_length ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, $max_length ) : '';
	}

	/**
	 * A site-relative path ("/casino/") or an absolute http(s) URL; '' when empty.
	 *
	 * @param mixed  $value Raw value.
	 * @param string $label Label of the item, for the error message.
	 * @throws InvalidArgumentException When the value is not a usable URL.
	 */
	private function url( mixed $value, string $label ): string {
		$raw = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $raw ) {
			return '';
		}
		$is_path = str_starts_with( $raw, '/' ) && ! str_starts_with( $raw, '//' );
		$clean   = $is_path || 1 === preg_match( '#^https?://#i', $raw ) ? esc_url_raw( $raw, array( 'http', 'https' ) ) : '';
		if ( '' === $clean || mb_strlen( $clean ) > 500 ) {
			/* translators: %s: menu item label. */
			throw new InvalidArgumentException( sprintf( __( 'The URL of "%s" must start with / or http(s):// and be at most 500 characters.', 'bs-mega-menu' ), $label ) );
		}

		return $clean;
	}

	/**
	 * Whether a node links to the page being viewed.
	 *
	 * @param array<string,mixed> $node         Tree node.
	 * @param string              $current_path Normalised path of the page being viewed.
	 */
	private function is_current( array $node, string $current_path ): bool {
		return '' !== $node['url'] && $this->normalize_path( $node['url'] ) === $current_path;
	}

	/**
	 * The page HTML is cached as static files by the Blazing Sun theme; drop
	 * them so every page shows the new menu.
	 */
	private function purge_page_cache(): void {
		$purge = array( '\BlazingSun\Optimization\StaticCacheGenerator', 'purge' );
		if ( is_callable( $purge ) ) {
			call_user_func( $purge );
		}
	}
}
