<?php
/**
 * Catalog monitoring: categories and products that need the shop owner's attention.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Read-only lists, each paged; counts stop at COUNT_LIMIT so a large catalog does not make the page slow.
 * Quantities are summed over every shop's stock rows (good enough for a warning list).
 */
final class CatalogMonitor {

	/** Counts above this are shown as "more than". */
	public const COUNT_LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * The lists: key => title.
	 *
	 * @return array<string,string>
	 */
	public static function lists(): array {
		return array(
			'empty_categories'      => __( 'Empty categories', 'bs-store' ),
			'combinations_no_stock' => __( 'Products with combinations but nothing in stock', 'bs-store' ),
			'no_stock'              => __( 'Products without combinations and nothing in stock', 'bs-store' ),
			'disabled'              => __( 'Disabled products', 'bs-store' ),
			'no_images'             => __( 'Products without images', 'bs-store' ),
			'no_description'        => __( 'Products without description', 'bs-store' ),
			'no_price'              => __( 'Products without price', 'bs-store' ),
		);
	}

	/**
	 * One page of a list.
	 *
	 * @param string $key      List key.
	 * @param int    $paged    Page, from 1.
	 * @param int    $per_page Rows per page.
	 * @return array{rows:array<int,array{id:int,reference:string,name:string,active:int}>,total:int} Total is capped at COUNT_LIMIT.
	 */
	public function page( string $key, int $paged, int $per_page ): array {
		$query = $this->query( $key );
		if ( null === $query ) {
			return array(
				'rows'  => array(),
				'total' => 0,
			);
		}
		list( $sql, $params ) = $query;
		$per_page             = max( 1, $per_page );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $sql is one of the fixed queries below, with placeholders only.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM ({$sql} LIMIT %d) x", ...array_merge( $params, array( self::COUNT_LIMIT ) ) ) );
		$rows  = $this->db->get_results( $this->db->prepare( "{$sql} ORDER BY id ASC LIMIT %d OFFSET %d", ...array_merge( $params, array( $per_page, ( max( 1, $paged ) - 1 ) * $per_page ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => array_map(
				static fn( array $row ): array => array(
					'id'        => (int) $row['id'],
					'reference' => (string) $row['reference'],
					'name'      => (string) $row['name'],
					'active'    => (int) $row['active'],
				),
				is_array( $rows ) ? $rows : array()
			),
			'total' => $total,
		);
	}

	/**
	 * SELECT (id, reference, name, active) and its parameters for a list; null for an unknown list.
	 *
	 * @param string $key List key.
	 * @return array{0:string,1:array<int,string>}|null
	 */
	private function query( string $key ): ?array {
		$t = fn( string $table ): string => $this->db->prefix . 'bs_store_' . $table;
		if ( 'empty_categories' === $key ) {
			return array(
				"SELECT c.id_category AS id, '' AS reference, c.name, c.active FROM %i c WHERE c.id_parent > 0 AND c.is_root_category = 0 AND NOT EXISTS (SELECT 1 FROM %i cp WHERE cp.id_category = c.id_category)",
				array( $t( 'category' ), $t( 'category_product' ) ),
			);
		}
		$stock = static fn( string $rows ): string => 'COALESCE((SELECT SUM(sa.quantity) FROM %i sa WHERE sa.id_product = p.id_product AND sa.id_product_attribute ' . $rows . '), 0) <= 0';
		$where = match ( $key ) {
			'combinations_no_stock' => array( 'EXISTS (SELECT 1 FROM %i pa WHERE pa.id_product = p.id_product) AND ' . $stock( '> 0' ), array( $t( 'product_attribute' ), $t( 'stock_available' ) ) ),
			'no_stock'              => array( 'NOT EXISTS (SELECT 1 FROM %i pa WHERE pa.id_product = p.id_product) AND ' . $stock( '= 0' ), array( $t( 'product_attribute' ), $t( 'stock_available' ) ) ),
			'disabled'              => array( 'p.active = 0', array() ),
			'no_images'             => array( 'NOT EXISTS (SELECT 1 FROM %i i WHERE i.id_product = p.id_product)', array( $t( 'image' ) ) ),
			'no_description'        => array( "p.description = ''", array() ),
			'no_price'              => array( 'p.price = 0', array() ),
			default                 => null,
		};

		return null === $where ? null : array( 'SELECT p.id_product AS id, p.reference, p.name, p.active FROM %i p WHERE ' . $where[0], array_merge( array( $t( 'product' ) ), $where[1] ) );
	}
}
