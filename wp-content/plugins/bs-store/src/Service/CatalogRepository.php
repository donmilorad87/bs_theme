<?php
/**
 * Read-only access to categories, brands (manufacturers) and suppliers for the storefront.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Each table is read whole once per request and kept: these lists are short, and the storefront asks for
 * the same rows many times (links, breadcrumbs, menus).
 * shortcut: whole-table reads; switch to per-row queries if a shop ever has thousands of categories.
 */
final class CatalogRepository {

	/**
	 * Rows read in this request, by table, keyed by id.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private array $tables = array();

	/**
	 * Customer groups the storefront is limited to; null = no limit (admin screens).
	 *
	 * @var int[]|null
	 */
	private ?array $groups = null;

	/**
	 * Category ids the limited groups may see, read on first use.
	 *
	 * @var array<int,true>|null
	 */
	private ?array $visible = null;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Limits the storefront to the categories these customer groups may see (category_group), as thirty bees does.
	 *
	 * @param int[] $groups Customer group ids.
	 */
	public function limit_to_groups( array $groups ): void {
		$this->groups  = array_map( 'intval', $groups );
		$this->visible = null;
	}

	/**
	 * Whether the visitor's groups may see a category (always true without a limit).
	 *
	 * @param int $id Category id.
	 */
	public function visible( int $id ): bool {
		if ( null === $this->groups ) {
			return true;
		}
		if ( null === $this->visible ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			$rows          = $this->db->get_results( $this->db->prepare( 'SELECT id_category, id_group FROM %i', $this->db->prefix . 'bs_store_category_group' ), ARRAY_A );
			$this->visible = array();
			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				if ( in_array( (int) $row['id_group'], $this->groups, true ) ) {
					$this->visible[ (int) $row['id_category'] ] = true;
				}
			}
		}

		return isset( $this->visible[ $id ] );
	}

	/**
	 * One category (active or not).
	 *
	 * @param int $id Category id.
	 * @return array<string,mixed>|null
	 */
	public function category( int $id ): ?array {
		return $this->all( 'category', 'id_category' )[ $id ] ?? null;
	}

	/**
	 * Id of the active category with a friendly URL, 0 when none.
	 *
	 * @param string $rewrite Friendly URL.
	 */
	public function category_id_by_rewrite( string $rewrite ): int {
		foreach ( $this->all( 'category', 'id_category' ) as $id => $row ) {
			if ( 1 === (int) $row['active'] && (int) $row['level_depth'] > 0 && $rewrite === (string) $row['link_rewrite'] && $this->visible( $id ) ) {
				return $id;
			}
		}

		return 0;
	}

	/**
	 * Ids of the active categories with a page of their own (below Home) that the visitor may see.
	 *
	 * @return int[]
	 */
	public function category_page_ids(): array {
		$ids = array();
		foreach ( $this->all( 'category', 'id_category' ) as $id => $row ) {
			if ( 1 === (int) $row['active'] && (int) $row['level_depth'] > 1 && $this->visible( (int) $id ) ) {
				$ids[] = (int) $id;
			}
		}

		return $ids;
	}

	/**
	 * Active subcategories in their order.
	 *
	 * @param int $id Parent category.
	 * @return array<int,array<string,mixed>>
	 */
	public function children( int $id ): array {
		$rows = array_filter(
			$this->all( 'category', 'id_category' ),
			fn( array $row ): bool => $id === (int) $row['id_parent'] && 1 === (int) $row['active'] && $this->visible( (int) $row['id_category'] )
		);
		uasort( $rows, static fn( array $a, array $b ): int => array( (int) $a['position'], (int) $a['id_category'] ) <=> array( (int) $b['position'], (int) $b['id_category'] ) );

		return array_values( $rows );
	}

	/**
	 * The category and its parents, top first (Root, Home, …, the category).
	 *
	 * @param int $id Category id.
	 * @return array<int,array<string,mixed>>
	 */
	public function chain( int $id ): array {
		$rows  = $this->all( 'category', 'id_category' );
		$chain = array();
		// A parent loop cannot run forever: there are not more ancestors than rows.
		for ( $step = 0, $limit = count( $rows ); $step < $limit && isset( $rows[ $id ] ); $step++ ) {
			array_unshift( $chain, $rows[ $id ] );
			$id = (int) $rows[ $id ]['id_parent'];
		}

		return $chain;
	}

	/**
	 * One manufacturer or supplier (active or not).
	 *
	 * @param string $kind manufacturer | supplier.
	 * @param int    $id   Id.
	 * @return array<string,mixed>|null
	 */
	public function brand( string $kind, int $id ): ?array {
		return $this->brands_table( $kind )[ $id ] ?? null;
	}

	/**
	 * Active manufacturers or suppliers, by name.
	 *
	 * @param string $kind manufacturer | supplier.
	 * @return array<int,array<string,mixed>>
	 */
	public function brands( string $kind ): array {
		$rows = array_filter( $this->brands_table( $kind ), static fn( array $row ): bool => 1 === (int) $row['active'] );
		uasort( $rows, static fn( array $a, array $b ): int => strcasecmp( (string) $a['name'], (string) $b['name'] ) );

		return array_values( $rows );
	}

	/**
	 * Id of the active manufacturer or supplier whose name gives this slug, 0 when none. They have no friendly-URL column:
	 * the slug is made from the name, as thirty bees does.
	 *
	 * @param string $kind manufacturer | supplier.
	 * @param string $slug Slug.
	 */
	public function brand_id_by_slug( string $kind, string $slug ): int {
		foreach ( $this->brands( $kind ) as $row ) {
			if ( StoreLinks::slug( (string) $row['name'] ) === $slug ) {
				return (int) $row[ 'id_' . $kind ];
			}
		}

		return 0;
	}

	/**
	 * Rows of the manufacturer or supplier table.
	 *
	 * @param string $kind manufacturer | supplier.
	 * @return array<int,array<string,mixed>>
	 */
	private function brands_table( string $kind ): array {
		return 'supplier' === $kind ? $this->all( 'supplier', 'id_supplier' ) : $this->all( 'manufacturer', 'id_manufacturer' );
	}

	/**
	 * Every row of a table keyed by id, read once per request.
	 *
	 * @param string $table   Table without prefix.
	 * @param string $primary Primary key column.
	 * @return array<int,array<string,mixed>>
	 */
	private function all( string $table, string $primary ): array {
		if ( ! isset( $this->tables[ $table ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; kept for the request.
			$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i', $this->db->prefix . 'bs_store_' . $table ), ARRAY_A );
			if ( ! is_array( $rows ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed read must leave a trace.
				error_log( '[bs-store] Reading ' . $table . ' failed: ' . $this->db->last_error );
				$rows = array();
			}
			$this->tables[ $table ] = array_column( $rows, null, $primary );
		}

		return $this->tables[ $table ];
	}
}
