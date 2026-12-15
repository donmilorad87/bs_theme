<?php
/**
 * Catalog price rules: their condition groups, and the specific prices they write for the products they reach.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * As in thirty bees, a rule is not read when prices are worked out: it writes one bs_store_specific_price row per
 * product (or per combination, when a condition names an attribute) with id_specific_price_rule set. The rows are
 * written again when the rule is saved and when a product is saved, and removed with the rule.
 *
 * Conditions: a product is reached when it matches every condition of at least one group; a rule without groups
 * reaches every product. Types: category, manufacturer, supplier, attribute, feature (value = feature value id).
 */
final class SpecificPriceRuleApplier {

	public const TYPES = array( 'category', 'manufacturer', 'supplier', 'attribute', 'feature' );

	/** Products read, and rows written, per query. */
	public const CHUNK = 500;

	/** Upper bound of chunks per rule: 2 000 × 500 = one million products. */
	private const MAX_CHUNKS = 2000;

	/** Upper bound of rules re-applied when one product is saved. */
	private const MAX_RULES = 1000;

	/** Columns written to bs_store_specific_price, with their placeholder. */
	private const COLUMNS = array(
		'id_specific_price_rule' => '%d',
		'id_cart'                => '%d',
		'id_product'             => '%d',
		'id_shop'                => '%d',
		'id_shop_group'          => '%d',
		'id_currency'            => '%d',
		'id_country'             => '%d',
		'id_group'               => '%d',
		'id_customer'            => '%d',
		'id_product_attribute'   => '%d',
		'price'                  => '%f',
		'from_quantity'          => '%d',
		'reduction'              => '%f',
		'reduction_tax'          => '%d',
		'reduction_type'         => '%s',
		'from'                   => "NULLIF(%s, '')",
		'to'                     => "NULLIF(%s, '')",
	);

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Combinations of one product a rule reaches: 0 for the product as a whole, else combination ids. Pure.
	 *
	 * @param array<int,array<int,array{type:string,value:int|string}>> $groups  Condition groups of the rule.
	 * @param array<string,mixed>                                       $product categories, id_manufacturer, suppliers, features (feature value ids), combinations (id => attribute ids).
	 * @return int[] Sorted, each once.
	 */
	public static function affected( array $groups, array $product ): array {
		if ( array() === $groups ) {
			return array( 0 );
		}
		$reached = array();
		foreach ( $groups as $conditions ) {
			$attributes = array();
			foreach ( $conditions as $condition ) {
				if ( 'attribute' === $condition['type'] ) {
					$attributes[] = (int) $condition['value'];
				} elseif ( ! self::has( $product, (string) $condition['type'], (int) $condition['value'] ) ) {
					continue 2;
				}
			}
			if ( array() === $attributes ) {
				$reached[] = 0;
				continue;
			}
			foreach ( $product['combinations'] ?? array() as $id_product_attribute => $owned ) {
				if ( array() === array_diff( $attributes, array_map( 'intval', $owned ) ) ) {
					$reached[] = (int) $id_product_attribute;
				}
			}
		}
		$reached = array_values( array_unique( $reached ) );
		sort( $reached );

		return $reached;
	}

	/**
	 * Specific price row a rule writes for one product or combination. Pure.
	 *
	 * @param array<string,mixed> $rule                 Rule row (reduction in percent for a percentage).
	 * @param int                 $id_product           Product.
	 * @param int                 $id_product_attribute Combination, 0 for the whole product.
	 * @return array<string,int|float|string|null>
	 */
	public static function row( array $rule, int $id_product, int $id_product_attribute ): array {
		$percentage = 'percentage' === $rule['reduction_type'];

		return array(
			'id_specific_price_rule' => (int) $rule['id_specific_price_rule'],
			'id_cart'                => 0,
			'id_product'             => $id_product,
			'id_shop'                => (int) $rule['id_shop'],
			'id_shop_group'          => 0,
			'id_currency'            => (int) $rule['id_currency'],
			'id_country'             => (int) $rule['id_country'],
			'id_group'               => (int) $rule['id_group'],
			'id_customer'            => 0,
			'id_product_attribute'   => $id_product_attribute,
			'price'                  => round( (float) $rule['price'], 6 ),
			'from_quantity'          => (int) $rule['from_quantity'],
			'reduction'              => $percentage ? round( (float) $rule['reduction'] / 100, 6 ) : (float) $rule['reduction'],
			'reduction_tax'          => (int) $rule['reduction_tax'],
			'reduction_type'         => $percentage ? 'percentage' : 'amount',
			'from'                   => self::date( $rule['from'] ?? null ),
			'to'                     => self::date( $rule['to'] ?? null ),
		);
	}

	/**
	 * Writes a rule's rows again for every product, or for one product only.
	 *
	 * @param int      $id_rule    Rule.
	 * @param int|null $id_product Only this product; null for all.
	 */
	public function apply_rule( int $id_rule, ?int $id_product = null ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$rule = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_specific_price_rule = %d', $this->table( 'specific_price_rule' ), $id_rule ), ARRAY_A );
		if ( ! is_array( $rule ) ) {
			self::log( 'Catalog price rule ' . $id_rule . ' not found.' );
			return false;
		}
		$groups = $this->conditions( $id_rule );
		$done   = $this->clear( $id_rule, $id_product );
		$after  = null === $id_product ? 0 : $id_product - 1;
		for ( $chunk = 0; $chunk < self::MAX_CHUNKS; $chunk++ ) {
			$products = $this->products( $after, null === $id_product ? self::CHUNK : 1 );
			if ( array() === $products ) {
				break;
			}
			$facts = $this->facts( $products, $groups );
			$rows  = array();
			foreach ( $facts as $id => $product ) {
				foreach ( self::affected( $groups, $product ) as $id_product_attribute ) {
					$rows[] = self::row( $rule, $id, $id_product_attribute );
				}
			}
			$done  = $this->insert( $rows ) && $done;
			$after = (int) array_key_last( $products );
			if ( null !== $id_product || count( $products ) < self::CHUNK ) {
				break;
			}
		}

		return $done;
	}

	/**
	 * Writes the rows of every rule for one product; call it after the product is saved.
	 *
	 * @param int $id_product Product.
	 */
	public function apply_to_product( int $id_product ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_specific_price_rule FROM %i ORDER BY id_specific_price_rule LIMIT %d', $this->table( 'specific_price_rule' ), self::MAX_RULES ), ARRAY_A );
		$done = true;
		foreach ( array_column( is_array( $rows ) ? $rows : array(), 'id_specific_price_rule' ) as $id_rule ) {
			$done = $this->apply_rule( (int) $id_rule, $id_product ) && $done;
		}

		return $done;
	}

	/**
	 * Removes what a rule wrote and its conditions; the rule row itself is deleted by its model.
	 *
	 * @param int $id_rule Rule.
	 */
	public function delete_rule( int $id_rule ): bool {
		return $this->clear( $id_rule, null ) && $this->replace_conditions( $id_rule, array() );
	}

	/**
	 * Condition groups of a rule.
	 *
	 * @param int $id_rule Rule.
	 * @return array<int,array<int,array{type:string,value:int}>> Group id => conditions.
	 */
	public function conditions( int $id_rule ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables; must be fresh.
		$rows   = $this->db->get_results(
			$this->db->prepare(
				'SELECT g.id_specific_price_rule_condition_group AS id_group, c.type, c.value FROM %i g LEFT JOIN %i c ON c.id_specific_price_rule_condition_group = g.id_specific_price_rule_condition_group WHERE g.id_specific_price_rule = %d ORDER BY g.id_specific_price_rule_condition_group, c.id_specific_price_rule_condition',
				$this->table( 'specific_price_rule_condition_group' ),
				$this->table( 'specific_price_rule_condition' ),
				$id_rule
			),
			ARRAY_A
		);
		$groups = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( in_array( $row['type'], self::TYPES, true ) ) {
				$groups[ (int) $row['id_group'] ][] = array(
					'type'  => (string) $row['type'],
					'value' => (int) $row['value'],
				);
			}
		}

		return $groups;
	}

	/**
	 * Replaces the condition groups of a rule. Empty groups and unknown types are dropped.
	 *
	 * @param int                                                       $id_rule Rule.
	 * @param array<int,array<int,array{type:string,value:int|string}>> $groups  Conditions per group.
	 */
	public function replace_conditions( int $id_rule, array $groups ): bool {
		$group_table = $this->table( 'specific_price_rule_condition_group' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$done = false !== $this->db->query( $this->db->prepare( 'DELETE c FROM %i c INNER JOIN %i g ON g.id_specific_price_rule_condition_group = c.id_specific_price_rule_condition_group WHERE g.id_specific_price_rule = %d', $this->table( 'specific_price_rule_condition' ), $group_table, $id_rule ) );
		$done = false !== $this->db->delete( $group_table, array( 'id_specific_price_rule' => $id_rule ), array( '%d' ) ) && $done;
		foreach ( $groups as $conditions ) {
			$conditions = array_filter( $conditions, static fn( array $c ): bool => in_array( $c['type'], self::TYPES, true ) && (int) $c['value'] > 0 );
			if ( array() === $conditions || false === $this->db->insert( $group_table, array( 'id_specific_price_rule' => $id_rule ), array( '%d' ) ) ) {
				continue;
			}
			$id_group = (int) $this->db->insert_id;
			foreach ( $conditions as $condition ) {
				$done = false !== $this->db->insert(
					$this->table( 'specific_price_rule_condition' ),
					array(
						'id_specific_price_rule_condition_group' => $id_group,
						'type'  => $condition['type'],
						'value' => (string) (int) $condition['value'],
					),
					array( '%d', '%s', '%s' )
				) && $done;
			}
		}
		// phpcs:enable
		if ( ! $done ) {
			self::log( 'Saving the conditions of catalog price rule ' . $id_rule . ' failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Deletes the rows a rule wrote, for all products or one.
	 *
	 * @param int      $id_rule    Rule.
	 * @param int|null $id_product Product, null for all.
	 */
	private function clear( int $id_rule, ?int $id_product ): bool {
		$table = $this->table( 'specific_price' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->query(
			null === $id_product
				? $this->db->prepare( 'DELETE FROM %i WHERE id_specific_price_rule = %d', $table, $id_rule )
				: $this->db->prepare( 'DELETE FROM %i WHERE id_specific_price_rule = %d AND id_product = %d', $table, $id_rule, $id_product )
		);
		// phpcs:enable
		if ( ! $done ) {
			self::log( 'Clearing the prices of catalog price rule ' . $id_rule . ' failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Next products after an id: id => manufacturer.
	 *
	 * @param int $after Last id already handled.
	 * @param int $limit How many.
	 * @return array<int,int>
	 */
	private function products( int $after, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; read in chunks.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id_product, id_manufacturer FROM %i WHERE id_product > %d ORDER BY id_product LIMIT %d', $this->table( 'product' ), $after, $limit ), ARRAY_A );
		$list = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$list[ (int) $row['id_product'] ] = (int) ( $row['id_manufacturer'] ?? 0 );
		}

		return $list;
	}

	/**
	 * What the conditions need to know about each product of a chunk; only the link tables the conditions use are read.
	 *
	 * @param array<int,int>                       $products Id => manufacturer.
	 * @param array<int,array<int,array<string,mixed>>> $groups   Condition groups.
	 * @return array<int,array<string,mixed>> Id => facts for affected().
	 */
	private function facts( array $products, array $groups ): array {
		$facts = array();
		foreach ( $products as $id => $manufacturer ) {
			$facts[ $id ] = array(
				'id_manufacturer' => $manufacturer,
				'categories'      => array(),
				'suppliers'       => array(),
				'features'        => array(),
				'combinations'    => array(),
			);
		}
		$types   = array_unique( array_column( array_merge( array(), ...array_values( $groups ) ), 'type' ) );
		$sources = array(
			'category' => array( 'categories', 'SELECT id_product, id_category AS value FROM %i WHERE id_product IN ', 'category_product' ),
			'supplier' => array( 'suppliers', 'SELECT id_product, id_supplier AS value FROM %i WHERE id_product IN ', 'product_supplier' ),
			'feature'  => array( 'features', 'SELECT id_product, id_feature_value AS value FROM %i WHERE id_product IN ', 'feature_product' ),
		);
		foreach ( array_intersect_key( $sources, array_flip( $types ) ) as list( $key, $sql, $table ) ) {
			foreach ( $this->linked( $sql, array( $this->table( $table ) ), array_keys( $products ) ) as $row ) {
				$facts[ (int) $row['id_product'] ][ $key ][] = (int) $row['value'];
			}
		}
		if ( in_array( 'attribute', $types, true ) ) {
			$sql = 'SELECT pa.id_product, pa.id_product_attribute, pac.id_attribute AS value FROM %i pa INNER JOIN %i pac ON pac.id_product_attribute = pa.id_product_attribute WHERE pa.id_product IN ';
			foreach ( $this->linked( $sql, array( $this->table( 'product_attribute' ), $this->table( 'product_attribute_combination' ) ), array_keys( $products ) ) as $row ) {
				$facts[ (int) $row['id_product'] ]['combinations'][ (int) $row['id_product_attribute'] ][] = (int) $row['value'];
			}
		}

		return $facts;
	}

	/**
	 * Rows of a link table for a list of products.
	 *
	 * @param string   $sql    Query up to "IN ", with %i for the tables.
	 * @param string[] $tables Table names.
	 * @param int[]    $ids    Product ids (at most CHUNK).
	 * @return array<int,array<string,mixed>>
	 */
	private function linked( string $sql, array $tables, array $ids ): array {
		$in = '(' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom tables; $sql and $in hold only placeholders and fixed text.
		$rows = $this->db->get_results( $this->db->prepare( $sql . $in, ...$tables, ...$ids ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Inserts specific price rows, CHUNK rows per query.
	 *
	 * @param array<int,array<string,int|float|string|null>> $rows Rows from row().
	 */
	private function insert( array $rows ): bool {
		$done    = true;
		$columns = '(`' . implode( '`, `', array_keys( self::COLUMNS ) ) . '`)';
		$tuple   = '(' . implode( ', ', self::COLUMNS ) . ')';
		foreach ( array_chunk( $rows, self::CHUNK ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $row ) {
				array_push( $values, ...array_values( array_map( static fn( $value ) => $value ?? '', $row ) ) );
			}
			$sql = 'INSERT INTO %i ' . $columns . ' VALUES ' . implode( ', ', array_fill( 0, count( $chunk ), $tuple ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table; $sql holds only placeholders and fixed column names.
			$done = false !== $this->db->query( $this->db->prepare( $sql, $this->table( 'specific_price' ), ...$values ) ) && $done;
		}
		if ( ! $done ) {
			self::log( 'Writing catalog price rule prices failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Whether a product has a condition's category, manufacturer, supplier or feature value.
	 *
	 * @param array<string,mixed> $product Facts.
	 * @param string              $type    Condition type (not attribute).
	 * @param int                 $value   Id.
	 */
	private static function has( array $product, string $type, int $value ): bool {
		return match ( $type ) {
			'category'     => in_array( $value, array_map( 'intval', $product['categories'] ?? array() ), true ),
			'manufacturer' => (int) ( $product['id_manufacturer'] ?? 0 ) === $value,
			'supplier'     => in_array( $value, array_map( 'intval', $product['suppliers'] ?? array() ), true ),
			'feature'      => in_array( $value, array_map( 'intval', $product['features'] ?? array() ), true ),
			default        => false,
		};
	}

	/**
	 * A rule date for the row; null when not set.
	 *
	 * @param mixed $value Column value.
	 */
	private static function date( $value ): ?string {
		$value = (string) $value;

		return '' === $value || str_starts_with( $value, '0000-00-00' ) ? null : $value;
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Table without prefix.
	 */
	private function table( string $name ): string {
		return $this->db->prefix . 'bs_store_' . $name;
	}

	/**
	 * Leaves a trace of a failure.
	 *
	 * @param string $message What went wrong.
	 */
	private static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
		error_log( '[bs-store] ' . $message );
	}
}
