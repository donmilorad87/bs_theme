<?php
/**
 * Catalogue reads the store API needs beyond the storefront's: combined product filters and customer-group access.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Api;

use BlazingSun\Store\Model\Product;
use BlazingSun\Store\Service\Configuration;
use BlazingSun\Store\Service\ProductSearch;
use wpdb;

/**
 * Group access as in thirty bees: a category is shown to a group listed for it (table category_group); a product is
 * shown when it is enabled, visible in the catalogue (or in search for a search) and in at least one enabled category
 * the caller's groups may see.
 */
final class CatalogReader {

	/** Sort keys => SQL. position = the category's order with a category filter, newest first otherwise. */
	public const SORTS = array(
		'position'      => '',
		'name:asc'      => 'p.name ASC',
		'name:desc'     => 'p.name DESC',
		'price:asc'     => 'p.price ASC',
		'price:desc'    => 'p.price DESC',
		'date_add:desc' => 'p.date_add DESC',
		'date_add:asc'  => 'p.date_add ASC',
	);

	/** Most attribute or feature values one request may filter on. */
	public const MAX_VALUES = 20;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Groups of a customer (all of them, the default group included).
	 *
	 * @param int $id_customer Customer.
	 * @return int[]
	 */
	public function customer_groups( int $id_customer ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT id_group FROM %i WHERE id_customer = %d', $this->table( 'customer_group' ), $id_customer ) );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Groups allowed to see each category.
	 *
	 * @return array<int,int[]> Category id => group ids.
	 */
	public function category_groups(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; one small read per request.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_category, id_group FROM %i', $this->table( 'category_group' ) ), ARRAY_A );
		$by   = array();
		foreach ( $this->rows( $rows ) as $row ) {
			$by[ (int) $row['id_category'] ][] = (int) $row['id_group'];
		}

		return $by;
	}

	/**
	 * Ids of the enabled countries an enabled carrier delivers to.
	 *
	 * @return int[]
	 */
	public function shipping_country_ids(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$ids = $this->db->get_col(
			$this->db->prepare(
				'SELECT DISTINCT co.id_country FROM %i co JOIN %i cz ON cz.id_zone = co.id_zone JOIN %i ca ON ca.id_carrier = cz.id_carrier AND ca.active = 1 AND ca.deleted = 0 WHERE co.active = 1 ORDER BY co.id_country',
				$this->table( 'country' ),
				$this->table( 'carrier_zone' ),
				$this->table( 'carrier' )
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * One page of products the groups may see, matching every filter given.
	 *
	 * @param array<string,mixed> $filter   ProductQuery keys (see where()).
	 * @param int[]               $groups   Caller's groups.
	 * @param int                 $page     Page, from 1.
	 * @param int                 $per_page Page size.
	 * @param string              $sort     One of SORTS.
	 * @return array{rows:Product[],total:int}
	 */
	public function products( array $filter, array $groups, int $page, int $per_page, string $sort ): array {
		list( $where, $params ) = $this->where( $filter, $groups );
		$order                  = self::SORTS[ $sort ] ?? '';
		$order_params           = array();
		if ( '' === $order ) {
			$category = (int) ( $filter['category'] ?? 0 );
			$order    = $category > 0 ? '(SELECT MIN(po.position) FROM %i po WHERE po.id_product = p.id_product AND po.id_category = %d) ASC' : 'p.date_add DESC';
			if ( $category > 0 ) {
				$order_params = array( $this->table( 'category_product' ), $category );
			}
		}
		$from = 'FROM %i p WHERE ' . $where;
		array_unshift( $params, $this->table( 'product' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $from holds placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from}", ...$params ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $order comes from SORTS or fixed text with placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.* {$from} ORDER BY {$order}, p.id_product DESC LIMIT %d OFFSET %d", ...array( ...$params, ...$order_params, max( 1, $per_page ), ( max( 1, $page ) - 1 ) * max( 1, $per_page ) ) ), ARRAY_A );

		return array(
			'rows'  => array_map( static fn( array $row ): Product => new Product( $row ), $this->rows( $rows ) ),
			'total' => $total,
		);
	}

	/**
	 * Whether the groups may see a product (enabled, not hidden, in a category they may see).
	 *
	 * @param int   $id_product Product.
	 * @param int[] $groups     Caller's groups.
	 */
	public function product_visible( int $id_product, array $groups ): bool {
		list( $where, $params ) = $this->where(
			array(
				'id'  => $id_product,
				'any' => true,
			),
			$groups
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $where holds placeholders and fixed text.
		return (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i p WHERE {$where}", $this->table( 'product' ), ...$params ) ) > 0;
	}

	/**
	 * WHERE clause for products.
	 *
	 * @param array<string,mixed> $filter id, any (every visibility but "none"), category, manufacturer, supplier, q,
	 *                                    on_sale (with the date), new_since, price_min, price_max (base price, without
	 *                                    tax), features (feature value ids, all required), attributes (attribute ids).
	 * @param int[]               $groups Caller's groups.
	 * @return array{0:string,1:array<int,int|string|float>} SQL with placeholders, values.
	 */
	public function where( array $filter, array $groups ): array {
		$groups = array_values( array_unique( array_filter( array_map( 'intval', $groups ) ) ) );
		if ( array() === $groups ) {
			return array( '1 = 0', array() );
		}
		$visibility = ! empty( $filter['any'] ) ? "p.visibility IN ('both', 'catalog', 'search')" : ( '' !== (string) ( $filter['q'] ?? '' ) ? "p.visibility IN ('both', 'search')" : "p.visibility IN ('both', 'catalog')" );
		$in         = implode( ',', array_fill( 0, count( $groups ), '%d' ) );
		$sql        = array( 'p.active = 1', $visibility, "EXISTS (SELECT 1 FROM %i ga JOIN %i gc ON gc.id_category = ga.id_category AND gc.active = 1 JOIN %i gg ON gg.id_category = ga.id_category WHERE ga.id_product = p.id_product AND gg.id_group IN ({$in}))" );
		$params     = array_merge( array( $this->table( 'category_product' ), $this->table( 'category' ), $this->table( 'category_group' ) ), $groups );
		foreach ( $this->filters( $filter ) as $part ) {
			$sql[]  = $part[0];
			$params = array_merge( $params, $part[1] );
		}

		return array( implode( ' AND ', $sql ), $params );
	}

	/**
	 * Clauses of the optional filters.
	 *
	 * @param array<string,mixed> $filter Filter.
	 * @return array<int,array{0:string,1:array<int,int|string|float>}>
	 */
	private function filters( array $filter ): array {
		$parts = array();
		if ( (int) ( $filter['id'] ?? 0 ) > 0 ) {
			$parts[] = array( 'p.id_product = %d', array( (int) $filter['id'] ) );
		}
		if ( (int) ( $filter['category'] ?? 0 ) > 0 ) {
			$parts[] = array( 'EXISTS (SELECT 1 FROM %i fc WHERE fc.id_product = p.id_product AND fc.id_category = %d)', array( $this->table( 'category_product' ), (int) $filter['category'] ) );
		}
		if ( (int) ( $filter['manufacturer'] ?? 0 ) > 0 ) {
			$parts[] = array( 'p.id_manufacturer = %d', array( (int) $filter['manufacturer'] ) );
		}
		if ( (int) ( $filter['supplier'] ?? 0 ) > 0 ) {
			$parts[] = array( '(p.id_supplier = %d OR EXISTS (SELECT 1 FROM %i fs WHERE fs.id_product = p.id_product AND fs.id_supplier = %d))', array( (int) $filter['supplier'], $this->table( 'product_supplier' ), (int) $filter['supplier'] ) );
		}
		if ( '' !== (string) ( $filter['q'] ?? '' ) ) {
			// Matching products as Preferences → Search sets the rules (aliases, weights, close matches, in stock only).
			$ids     = ( new ProductSearch( $this->db, new Configuration( $this->db ) ) )->ids( (string) $filter['q'] );
			$parts[] = array() === $ids ? array( '1 = 0', array() ) : array( 'p.id_product IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
		}
		if ( '' !== (string) ( $filter['on_sale'] ?? '' ) ) {
			$now     = (string) $filter['on_sale'];
			$parts[] = array( "(p.on_sale = 1 OR EXISTS (SELECT 1 FROM %i sp WHERE sp.id_product = p.id_product AND sp.id_cart = 0 AND sp.id_customer = 0 AND sp.from_quantity <= 1 AND sp.reduction > 0 AND (sp.`from` IS NULL OR sp.`from` = '0000-00-00 00:00:00' OR sp.`from` <= %s) AND (sp.`to` IS NULL OR sp.`to` = '0000-00-00 00:00:00' OR sp.`to` >= %s)))", array( $this->table( 'specific_price' ), $now, $now ) );
		}
		if ( '' !== (string) ( $filter['new_since'] ?? '' ) ) {
			$parts[] = array( 'p.date_add >= %s', array( (string) $filter['new_since'] ) );
		}
		if ( isset( $filter['price_min'] ) ) {
			$parts[] = array( 'p.price >= %f', array( (float) $filter['price_min'] ) );
		}
		if ( isset( $filter['price_max'] ) ) {
			$parts[] = array( 'p.price <= %f', array( (float) $filter['price_max'] ) );
		}
		foreach ( array_slice( array_map( 'intval', (array) ( $filter['features'] ?? array() ) ), 0, self::MAX_VALUES ) as $value ) {
			$parts[] = array( 'EXISTS (SELECT 1 FROM %i ff WHERE ff.id_product = p.id_product AND ff.id_feature_value = %d)', array( $this->table( 'feature_product' ), $value ) );
		}
		foreach ( array_slice( array_map( 'intval', (array) ( $filter['attributes'] ?? array() ) ), 0, self::MAX_VALUES ) as $value ) {
			$parts[] = array( 'EXISTS (SELECT 1 FROM %i fa JOIN %i fac ON fac.id_product_attribute = fa.id_product_attribute WHERE fa.id_product = p.id_product AND fac.id_attribute = %d)', array( $this->table( 'product_attribute' ), $this->table( 'product_attribute_combination' ), $value ) );
		}

		return $parts;
	}

	/**
	 * Full name of a store table.
	 *
	 * @param string $table Table name without prefix.
	 */
	private function table( string $table ): string {
		return $this->db->prefix . 'bs_store_' . $table;
	}

	/**
	 * Result rows, or none when the query failed (logged).
	 *
	 * @param mixed $rows What get_results() returned.
	 * @return array<int,array<string,mixed>>
	 */
	private function rows( $rows ): array {
		if ( is_array( $rows ) ) {
			return array_values( $rows );
		}
		if ( '' !== $this->db->last_error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed read must leave a trace.
			error_log( '[bs-store] API catalogue read failed: ' . $this->db->last_error );
		}

		return array();
	}
}
