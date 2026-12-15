<?php
/**
 * Read-only access to products and what hangs off them, for the admin screens and the storefront.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Product;
use wpdb;

/**
 * Every method reads; nothing here writes. Ids are product ids unless the name says otherwise.
 */
final class ProductRepository {

	/** Most products on the best sellers page. */
	private const BEST_SELLERS = 500;

	/** Sort keys of by_category() and admin_page(), mapped to SQL columns. */
	private const STORE_ORDER = array(
		'position'  => 'cp.position',
		'name'      => 'p.name',
		'price'     => 'p.price',
		'date_add'  => 'p.date_add',
		'date_upd'  => 'p.date_upd',
		'reference' => 'p.reference',
	);

	private const ADMIN_ORDER = array(
		'id_product' => 'p.id_product',
		'name'       => 'p.name',
		'reference'  => 'p.reference',
		'category'   => 'category',
		'price'      => 'p.price',
		'quantity'   => 'quantity',
		'active'     => 'p.active',
	);

	/**
	 * Customer groups the storefront lists are limited to; null = no limit (admin screens).
	 *
	 * @var int[]|null
	 */
	private ?array $groups = null;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Limits the product lists (category, listings, accessories, sitemap) to products in a category one of these
	 * customer groups may see (category_group), as thirty bees does; an empty list shows nothing.
	 *
	 * @param int[] $groups Customer group ids.
	 */
	public function limit_to_groups( array $groups ): void {
		$groups       = array_values( array_unique( array_map( 'intval', $groups ) ) );
		$this->groups = array() === $groups ? array( 0 ) : $groups;
	}

	/**
	 * Whether the visitor's groups may see a product (always true without a limit).
	 *
	 * @param int $id Product id.
	 */
	public function visible( int $id ): bool {
		if ( null === $this->groups ) {
			return true;
		}
		list( $sql, $params ) = $this->group_clause();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $sql holds placeholders and fixed text.
		return (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i p WHERE p.id_product = %d{$sql}", $this->table( 'product' ), $id, ...$params ) ) > 0;
	}

	/**
	 * Condition on p.id_product for the group limit: SQL with placeholders and its values ('' without a limit).
	 *
	 * @return array{0:string,1:array<int,int|string>}
	 */
	private function group_clause(): array {
		if ( null === $this->groups ) {
			return array( '', array() );
		}
		$in = implode( ',', array_fill( 0, count( $this->groups ), '%d' ) );

		return array(
			" AND EXISTS (SELECT 1 FROM %i gcp JOIN %i gcg ON gcg.id_category = gcp.id_category WHERE gcp.id_product = p.id_product AND gcg.id_group IN ({$in}))",
			array( $this->table( 'category_product' ), $this->table( 'category_group' ), ...$this->groups ),
		);
	}

	/**
	 * One product.
	 *
	 * @param int $id Product id.
	 */
	public function find( int $id ): ?Product {
		return Product::find( $id );
	}

	/**
	 * Media-library id of the cover image; 0 when the product has no image.
	 *
	 * @param int $id Product id.
	 */
	public function cover_attachment_id( int $id ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$found = $this->db->get_var( $this->db->prepare( 'SELECT id_attachment FROM %i WHERE id_product = %d ORDER BY cover DESC, position ASC LIMIT 1', $this->table( 'image' ), $id ) );

		return (int) $found;
	}

	/**
	 * Images in display order.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{id_image:int,id_attachment:int,position:int,cover:int,legend:string}>
	 */
	public function images( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_image, id_attachment, position, cover, legend FROM %i WHERE id_product = %d ORDER BY position ASC, id_image ASC', $this->table( 'image' ), $id ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id_image'      => (int) $row['id_image'],
				'id_attachment' => (int) $row['id_attachment'],
				'position'      => (int) $row['position'],
				'cover'         => (int) $row['cover'],
				'legend'        => (string) $row['legend'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Ids of the categories the product is in.
	 *
	 * @param int $id Product id.
	 * @return int[]
	 */
	public function categories( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_category FROM %i WHERE id_product = %d ORDER BY id_category', $this->table( 'category_product' ), $id ), ARRAY_A );

		return array_map( 'intval', array_column( $this->rows( $rows ), 'id_category' ) );
	}

	/**
	 * Features with their value, in feature order.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{id_feature:int,id_feature_value:int,name:string,value:string,custom:int}> custom = 1 when the value was typed on this product.
	 */
	public function features( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT fp.id_feature, fp.id_feature_value, f.name, fv.value, fv.custom FROM %i fp JOIN %i f ON f.id_feature = fp.id_feature JOIN %i fv ON fv.id_feature_value = fp.id_feature_value WHERE fp.id_product = %d ORDER BY f.position, f.id_feature',
				$this->table( 'feature_product' ),
				$this->table( 'feature' ),
				$this->table( 'feature_value' ),
				$id
			),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'id_feature'       => (int) $row['id_feature'],
				'id_feature_value' => (int) $row['id_feature_value'],
				'name'             => (string) $row['name'],
				'value'            => (string) $row['value'],
				'custom'           => (int) $row['custom'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Tag names, alphabetically.
	 *
	 * @param int $id Product id.
	 * @return string[]
	 */
	public function tags( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT t.name FROM %i pt JOIN %i t ON t.id_tag = pt.id_tag WHERE pt.id_product = %d ORDER BY t.name', $this->table( 'product_tag' ), $this->table( 'tag' ), $id ), ARRAY_A );

		return array_map( 'strval', array_column( $this->rows( $rows ), 'name' ) );
	}

	/**
	 * Combinations: every column of product_attribute plus 'attributes' (ids of the attribute values it is made of).
	 *
	 * @param int $id Product id.
	 * @return array<int,array<string,mixed>> Rows keyed 0…n; each has id_product_attribute, reference, price, …, attributes (int[]).
	 */
	public function combinations( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->rows( $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_product = %d ORDER BY id_product_attribute', $this->table( 'product_attribute' ), $id ), ARRAY_A ) );
		if ( array() === $rows ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$links = $this->db->get_results( $this->db->prepare( 'SELECT pac.id_product_attribute, pac.id_attribute FROM %i pac JOIN %i pa ON pa.id_product_attribute = pac.id_product_attribute WHERE pa.id_product = %d', $this->table( 'product_attribute_combination' ), $this->table( 'product_attribute' ), $id ), ARRAY_A );
		$by    = array();
		foreach ( $this->rows( $links ) as $link ) {
			$by[ (int) $link['id_product_attribute'] ][] = (int) $link['id_attribute'];
		}
		foreach ( $rows as $index => $row ) {
			$rows[ $index ]['attributes'] = $by[ (int) $row['id_product_attribute'] ] ?? array();
		}

		return $rows;
	}

	/**
	 * Products of a category shown in the catalog (enabled, visibility "both" or "catalog").
	 *
	 * @param int    $id       Category id.
	 * @param int    $page     Page number, from 1.
	 * @param int    $per_page Products per page.
	 * @param string $order    Sort key (position | name | price | date_add | date_upd | reference), optionally followed by ":desc".
	 * @return array{rows:Product[],total:int}
	 */
	public function by_category( int $id, int $page, int $per_page, string $order = 'position' ): array {
		$parts    = explode( ':', $order );
		$column   = self::STORE_ORDER[ $parts[0] ] ?? self::STORE_ORDER['position'];
		$way      = 'desc' === ( $parts[1] ?? '' ) ? 'DESC' : 'ASC';
		$per_page = max( 1, $per_page );
		$limit    = $this->group_clause();
		$from     = 'FROM %i p JOIN %i cp ON cp.id_product = p.id_product WHERE cp.id_category = %d AND p.active = 1 AND p.visibility IN (\'both\', \'catalog\')' . $limit[0];
		$params   = array( $this->table( 'product' ), $this->table( 'category_product' ), $id, ...$limit[1] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables; $from is fixed text with placeholders.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from}", ...$params ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables; $column and $way come from fixed lists.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.* {$from} ORDER BY {$column} {$way}, p.id_product LIMIT %d OFFSET %d", ...array( ...$params, $per_page, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A );

		return array(
			'rows'  => array_map( static fn( array $row ): Product => new Product( $row ), $this->rows( $rows ) ),
			'total' => $total,
		);
	}

	/**
	 * Ids and change dates of the products shown in the catalogue (enabled, visibility "both" or "catalog", within the
	 * group limit), newest change first: the store's sitemap.
	 *
	 * @param int $limit Most rows.
	 * @return array<int,array{id_product:int,date_upd:string}>
	 */
	public function catalog_rows( int $limit ): array {
		list( $where, $params ) = $this->group_clause();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $where holds placeholders and fixed text.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.id_product, p.date_upd FROM %i p WHERE p.active = 1 AND p.visibility IN ('both', 'catalog'){$where} ORDER BY p.date_upd DESC LIMIT %d", $this->table( 'product' ), ...array( ...$params, max( 1, $limit ) ) ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id_product' => (int) $row['id_product'],
				'date_upd'   => (string) $row['date_upd'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Enabled products that may appear in search results (visibility "both" or "search"), for a search index.
	 *
	 * @return array<int,array{id_product:int,name:string,reference:string,description_short:string,link_rewrite:string}>
	 */
	public function search_candidates(): array {
		// shortcut: one query for the whole catalog; page it when a shop passes some ten thousand products.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT id_product, name, reference, description_short, link_rewrite FROM %i WHERE active = 1 AND visibility IN ('both', 'search') ORDER BY id_product", $this->table( 'product' ) ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id_product'        => (int) $row['id_product'],
				'name'              => (string) $row['name'],
				'reference'         => (string) $row['reference'],
				'description_short' => (string) $row['description_short'],
				'link_rewrite'      => (string) $row['link_rewrite'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Products whose name or reference contains a text (the back-office product pickers).
	 *
	 * @param string $term    Text typed.
	 * @param int    $limit   Most rows returned.
	 * @param int[]  $exclude Product ids left out.
	 * @return array<int,array{id:int,name:string,reference:string}>
	 */
	public function search( string $term, int $limit = 20, array $exclude = array() ): array {
		$like    = '%' . $this->db->esc_like( $term ) . '%';
		$exclude = array_values( array_filter( array_map( 'intval', $exclude ) ) );
		$not_in  = array() === $exclude ? '' : ' AND id_product NOT IN (' . implode( ',', array_fill( 0, count( $exclude ), '%d' ) ) . ')';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $not_in holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT id_product, name, reference FROM %i WHERE (name LIKE %s OR reference LIKE %s OR id_product = %d){$not_in} ORDER BY name LIMIT %d", ...array( $this->table( 'product' ), $like, $like, (int) $term, ...$exclude, max( 1, $limit ) ) ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id'        => (int) $row['id_product'],
				'name'      => (string) $row['name'],
				'reference' => (string) $row['reference'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Id, name and reference of some products, in the order of the ids given (what a picker shows as already chosen).
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int,array{id:int,name:string,reference:string}>
	 */
	public function labels( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only placeholders.
		$rows = array_column( $this->rows( $this->db->get_results( $this->db->prepare( "SELECT id_product, name, reference FROM %i WHERE id_product IN ({$in})", $this->table( 'product' ), ...$ids ), ARRAY_A ) ), null, 'id_product' );
		$out  = array();
		foreach ( $ids as $id ) {
			if ( isset( $rows[ $id ] ) ) {
				$out[] = array(
					'id'        => $id,
					'name'      => (string) $rows[ $id ]['name'],
					'reference' => (string) $rows[ $id ]['reference'],
				);
			}
		}

		return $out;
	}

	/**
	 * One page of the back-office product list.
	 *
	 * @param array{search?:string,category?:int,orderby?:string,order?:string,paged?:int,per_page?:int} $args Filters.
	 * @return array{rows:array<int,array{id_product:int,name:string,reference:string,price:float,active:int,id_tax_rules_group:int,category:string,cover:int,quantity:int}>,total:int}
	 */
	public function admin_page( array $args ): array {
		$where  = array( '1 = 1' );
		$params = array();
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$where[] = '(p.name LIKE %s OR p.reference LIKE %s)';
			$like    = '%' . $this->db->esc_like( $search ) . '%';
			array_push( $params, $like, $like );
		}
		if ( ( $args['category'] ?? 0 ) > 0 ) {
			$where[] = 'EXISTS (SELECT 1 FROM %i fc WHERE fc.id_product = p.id_product AND fc.id_category = %d)';
			array_push( $params, $this->table( 'category_product' ), (int) $args['category'] );
		}
		$where_sql = implode( ' AND ', $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $where_sql holds only placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i p WHERE {$where_sql}", $this->table( 'product' ), ...$params ) );

		$column   = self::ADMIN_ORDER[ $args['orderby'] ?? '' ] ?? 'p.id_product';
		$way      = 'asc' === strtolower( (string) ( $args['order'] ?? '' ) ) ? 'ASC' : 'DESC';
		$per_page = max( 1, (int) ( $args['per_page'] ?? 50 ) );
		$select   = 'SELECT p.id_product, p.name, p.reference, p.price, p.active, p.id_tax_rules_group, c.name AS category,'
			. ' (SELECT i.id_attachment FROM %i i WHERE i.id_product = p.id_product ORDER BY i.cover DESC, i.position ASC LIMIT 1) AS cover,'
			. ' (SELECT COALESCE(SUM(s.quantity), 0) FROM %i s WHERE s.id_product = p.id_product AND s.id_product_attribute = 0) AS quantity'
			. ' FROM %i p LEFT JOIN %i c ON c.id_category = p.id_category_default';
		$tables   = array( $this->table( 'image' ), $this->table( 'stock_available' ), $this->table( 'product' ), $this->table( 'category' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $select / $where_sql hold placeholders and fixed text, $column / $way come from fixed lists.
		$rows = $this->db->get_results( $this->db->prepare( "{$select} WHERE {$where_sql} ORDER BY {$column} {$way}, p.id_product DESC LIMIT %d OFFSET %d", ...array( ...$tables, ...$params, $per_page, ( max( 1, (int) ( $args['paged'] ?? 1 ) ) - 1 ) * $per_page ) ), ARRAY_A );

		return array(
			'rows'  => array_map(
				static fn( array $row ): array => array(
					'id_product'         => (int) $row['id_product'],
					'name'               => (string) $row['name'],
					'reference'          => (string) $row['reference'],
					'price'              => (float) $row['price'],
					'active'             => (int) $row['active'],
					'id_tax_rules_group' => (int) $row['id_tax_rules_group'],
					'category'           => (string) $row['category'],
					'cover'              => (int) $row['cover'],
					'quantity'           => (int) $row['quantity'],
				),
				$this->rows( $rows )
			),
			'total' => $total,
		);
	}

	/**
	 * Id of the product with a friendly URL (an enabled one first), 0 when none. Disabled products are found too,
	 * so the storefront can follow their redirect.
	 *
	 * @param string $rewrite Friendly URL.
	 */
	public function id_by_rewrite( string $rewrite ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT id_product FROM %i WHERE link_rewrite = %s ORDER BY active DESC, id_product LIMIT 1', $this->table( 'product' ), $rewrite ) );
	}

	/**
	 * Products shown in a storefront list other than a category: enabled, visible in the catalog (in search for 'search').
	 *
	 * @param array{manufacturer?:int,supplier?:int,new_since?:string,prices_drop?:string,search?:string,best_sales?:bool} $filter
	 *        One filter: a brand, a supplier, added since a date, with a running discount at a date ("Y-m-d H:i:s"), or words.
	 * @param int    $page     Page number, from 1.
	 * @param int    $per_page Products per page.
	 * @param string $order    Sort key as in by_category() (position = newest first here).
	 * @return array{rows:Product[],total:int}
	 */
	public function listing( array $filter, int $page, int $per_page, string $order = 'position' ): array {
		if ( isset( $filter['search'] ) ) {
			$filter['ids'] = ( new ProductSearch( $this->db, new Configuration( $this->db ) ) )->ids( (string) $filter['search'] );
		}
		if ( isset( $filter['best_sales'] ) ) {
			// Best sellers come in the order of units sold (the FIELD() order below).
			$filter['ids'] = $this->best_seller_ids();
		}
		list( $where, $params ) = $this->listing_where( $filter );
		$parts                  = explode( ':', $order );
		$column                 = 'position' === $parts[0] ? 'p.date_add' : ( self::STORE_ORDER[ $parts[0] ] ?? 'p.date_add' );
		$way                    = 'asc' === ( $parts[1] ?? ( 'position' === $parts[0] ? 'desc' : 'asc' ) ) ? 'ASC' : 'DESC';
		if ( 'position' === $parts[0] && ! empty( $filter['ids'] ) ) {
			// Search results: best match first (the ids are integers from ProductSearch).
			$column = 'FIELD(p.id_product, ' . implode( ',', array_map( 'intval', $filter['ids'] ) ) . ')';
			$way    = 'ASC';
		}
		$per_page = max( 1, $per_page );
		$limit    = $this->group_clause();
		$from     = 'FROM %i p WHERE p.active = 1 AND ' . $where . $limit[0];
		$params   = array( $this->table( 'product' ), ...$params, ...$limit[1] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $from holds placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from}", ...$params ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $column and $way come from fixed lists.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.* {$from} ORDER BY {$column} {$way}, p.id_product DESC LIMIT %d OFFSET %d", ...array( ...$params, $per_page, ( max( 1, $page ) - 1 ) * $per_page ) ), ARRAY_A );

		return array(
			'rows'  => array_map( static fn( array $row ): Product => new Product( $row ), $this->rows( $rows ) ),
			'total' => $total,
		);
	}

	/**
	 * Media-library id of the cover image of several products.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int,int> Product id => attachment id (products without an image are left out).
	 */
	public function covers( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( array() === $ids ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only placeholders.
		$rows   = $this->rows( $this->db->get_results( $this->db->prepare( "SELECT id_product, id_attachment FROM %i WHERE id_product IN ({$in}) ORDER BY cover ASC, position DESC", $this->table( 'image' ), ...$ids ), ARRAY_A ) );
		$covers = array();
		foreach ( $rows as $row ) {
			// Rows come worst first, so the cover (or the first image) is written last.
			$covers[ (int) $row['id_product'] ] = (int) $row['id_attachment'];
		}

		return $covers;
	}

	/**
	 * Enabled accessories of a product ("you may also like").
	 *
	 * @param int $id Product id.
	 * @return Product[]
	 */
	public function accessories( int $id ): array {
		list( $limit, $params ) = $this->group_clause();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $limit holds placeholders and fixed text.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.* FROM %i a JOIN %i p ON p.id_product = a.id_product_2 WHERE a.id_product_1 = %d AND p.active = 1 AND p.visibility IN ('both', 'catalog'){$limit} ORDER BY p.name", $this->table( 'accessory' ), $this->table( 'product' ), $id, ...$params ), ARRAY_A );

		return array_map( static fn( array $row ): Product => new Product( $row ), $this->rows( $rows ) );
	}

	/**
	 * Contents of a pack.
	 *
	 * @param int $id Pack product id.
	 * @return array<int,array{id_product:int,id_product_attribute:int,quantity:int,name:string,active:int}>
	 */
	public function pack_items( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT k.id_product_item, k.id_product_attribute_item, k.quantity, p.name, p.active FROM %i k JOIN %i p ON p.id_product = k.id_product_item WHERE k.id_product_pack = %d ORDER BY p.name', $this->table( 'pack' ), $this->table( 'product' ), $id ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id_product'           => (int) $row['id_product_item'],
				'id_product_attribute' => (int) $row['id_product_attribute_item'],
				'quantity'             => (int) $row['quantity'],
				'name'                 => (string) $row['name'],
				'active'               => (int) $row['active'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Downloadable documents of a product.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{file:int,name:string,description:string,file_size:int}> file = media-library id.
	 */
	public function attachments( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT a.file, a.name, a.description, a.file_size FROM %i pa JOIN %i a ON a.id_attachment = pa.id_attachment WHERE pa.id_product = %d ORDER BY a.name', $this->table( 'product_attachment' ), $this->table( 'attachment' ), $id ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'file'        => (int) $row['file'],
				'name'        => (string) $row['name'],
				'description' => (string) $row['description'],
				'file_size'   => (int) $row['file_size'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Customization fields (text or file) a buyer fills in.
	 *
	 * @param int $id Product id.
	 * @return array<int,array{id_customization_field:int,type:int,required:int,name:string}> type 0 = file, 1 = text.
	 */
	public function customization_fields( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_customization_field, `type`, `required`, name FROM %i WHERE id_product = %d ORDER BY id_customization_field', $this->table( 'customization_field' ), $id ), ARRAY_A );

		return array_map(
			static fn( array $row ): array => array(
				'id_customization_field' => (int) $row['id_customization_field'],
				'type'                   => (int) $row['type'],
				'required'               => (int) $row['required'],
				'name'                   => (string) $row['name'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Attribute values used by a product's combinations, with their group, in group and value order (the combination picker).
	 *
	 * @param int $id Product id.
	 * @return array<int,array{id_attribute_group:int,group_name:string,group_type:string,id_attribute:int,name:string,color:string}>
	 */
	public function attribute_values( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT DISTINCT g.id_attribute_group, g.public_name, g.name AS group_label, g.group_type, g.position AS group_position, a.id_attribute, a.name, a.color, a.position FROM %i pa JOIN %i pac ON pac.id_product_attribute = pa.id_product_attribute JOIN %i a ON a.id_attribute = pac.id_attribute JOIN %i g ON g.id_attribute_group = a.id_attribute_group WHERE pa.id_product = %d ORDER BY g.position, g.id_attribute_group, a.position, a.id_attribute',
				$this->table( 'product_attribute' ),
				$this->table( 'product_attribute_combination' ),
				$this->table( 'attribute' ),
				$this->table( 'attribute_group' ),
				$id
			),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'id_attribute_group' => (int) $row['id_attribute_group'],
				'group_name'         => '' !== (string) $row['public_name'] ? (string) $row['public_name'] : (string) $row['group_label'],
				'group_type'         => in_array( $row['group_type'], array( 'select', 'radio', 'color' ), true ) ? (string) $row['group_type'] : 'select',
				'id_attribute'       => (int) $row['id_attribute'],
				'name'               => (string) $row['name'],
				'color'              => (string) $row['color'],
			),
			$this->rows( $rows )
		);
	}

	/**
	 * Images chosen for each combination.
	 *
	 * @param int $id Product id.
	 * @return array<int,int[]> Combination id => media-library ids, in image order.
	 */
	public function combination_images( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT pai.id_product_attribute, i.id_attachment FROM %i pai JOIN %i i ON i.id_image = pai.id_image WHERE i.id_product = %d ORDER BY i.position, i.id_image', $this->table( 'product_attribute_image' ), $this->table( 'image' ), $id ), ARRAY_A );
		$by   = array();
		foreach ( $this->rows( $rows ) as $row ) {
			$by[ (int) $row['id_product_attribute'] ][] = (int) $row['id_attachment'];
		}

		return $by;
	}

	/**
	 * WHERE clause of listing() for its one filter.
	 *
	 * @param array<string,mixed> $filter Filter; a search also holds 'ids', the matching products from ProductSearch.
	 * @return array{0:string,1:array<int,int|string>} SQL with placeholders, values.
	 */
	private function listing_where( array $filter ): array {
		$catalog = "p.visibility IN ('both', 'catalog')";
		if ( isset( $filter['search'] ) ) {
			$ids = array_map( 'intval', (array) ( $filter['ids'] ?? array() ) );

			return array() === $ids ? array( '1 = 0', array() ) : array( "p.visibility IN ('both', 'search') AND p.id_product IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
		}
		if ( isset( $filter['best_sales'] ) ) {
			$ids = array_map( 'intval', (array) ( $filter['ids'] ?? array() ) );

			return array() === $ids ? array( '1 = 0', array() ) : array( $catalog . ' AND p.id_product IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
		}
		if ( isset( $filter['manufacturer'] ) ) {
			return array( $catalog . ' AND p.id_manufacturer = %d', array( (int) $filter['manufacturer'] ) );
		}
		if ( isset( $filter['supplier'] ) ) {
			return array( $catalog . ' AND (p.id_supplier = %d OR EXISTS (SELECT 1 FROM %i ps WHERE ps.id_product = p.id_product AND ps.id_supplier = %d))', array( (int) $filter['supplier'], $this->table( 'product_supplier' ), (int) $filter['supplier'] ) );
		}
		if ( isset( $filter['new_since'] ) ) {
			return array( $catalog . ' AND p.date_add >= %s', array( (string) $filter['new_since'] ) );
		}
		if ( isset( $filter['prices_drop'] ) ) {
			$now = (string) $filter['prices_drop'];
			// A running discount of the product itself for every visitor: no cart, customer, or quantity step.
			$sql = $catalog . " AND EXISTS (SELECT 1 FROM %i sp WHERE sp.id_product = p.id_product AND sp.id_cart = 0 AND sp.id_customer = 0 AND sp.from_quantity <= 1 AND sp.reduction > 0 AND (sp.`from` IS NULL OR sp.`from` = '0000-00-00 00:00:00' OR sp.`from` <= %s) AND (sp.`to` IS NULL OR sp.`to` = '0000-00-00 00:00:00' OR sp.`to` >= %s))";

			return array( $sql, array( $this->table( 'specific_price' ), $now, $now ) );
		}

		return array( '1 = 0', array() );
	}

	/**
	 * Products of valid orders, most units sold first (the best sellers page, BS_DISPLAY_BEST_SELLERS).
	 *
	 * @return int[]
	 */
	private function best_seller_ids(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$ids = $this->db->get_col( $this->db->prepare( 'SELECT od.product_id FROM %i od JOIN %i o ON o.id_order = od.id_order WHERE o.valid = 1 GROUP BY od.product_id ORDER BY SUM(od.product_quantity) DESC, od.product_id LIMIT %d', $this->table( 'order_detail' ), $this->table( 'orders' ), self::BEST_SELLERS ) );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Tax rules of some tax rules groups with their rate, grouped by group id (the shape TaxCalculator::rate() reads).
	 *
	 * @param int[] $group_ids Tax rules group ids.
	 * @return array<int,array<int,array<string,mixed>>> Group id => rules.
	 */
	public function tax_rules( array $group_ids ): array {
		$group_ids = array_values( array_unique( array_filter( array_map( 'intval', $group_ids ) ) ) );
		if ( array() === $group_ids ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $group_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $in holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT tr.*, t.rate FROM %i tr JOIN %i t ON t.id_tax = tr.id_tax AND t.active = 1 AND t.deleted = 0 WHERE tr.id_tax_rules_group IN ({$in})", $this->table( 'tax_rule' ), $this->table( 'tax' ), ...$group_ids ), ARRAY_A );
		$by   = array();
		foreach ( $this->rows( $rows ) as $row ) {
			$by[ (int) $row['id_tax_rules_group'] ][] = $row;
		}

		return $by;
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
			error_log( '[bs-store] Reading products failed: ' . $this->db->last_error );
		}

		return array();
	}
}
