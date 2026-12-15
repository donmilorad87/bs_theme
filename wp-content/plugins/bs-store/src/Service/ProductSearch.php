<?php
/**
 * The store's product search (search page, search suggestions, store API): finds the products that match a query
 * with the rules of Preferences → Search and ranks them.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * Reads the product tables directly (no word index to keep up to date): a LIKE query picks candidate products, then
 * SearchScorer decides which of them match and ranks them. Only enabled products shown in search (visibility "both"
 * or "search") are returned, and with "Only products in stock" only those that can be ordered now. Callers add their
 * own limits (customer groups, categories) on top of the ids.
 */
final class ProductSearch {

	/** Most products scored for one search; the newest are kept when more contain the words. */
	public const MAX_CANDIDATES = 500;

	/** Setting holding the weight of each field, and its thirty bees default. */
	private const WEIGHTS = array(
		'name'              => array( 'BS_SEARCH_WEIGHT_PNAME', '6' ),
		'reference'         => array( 'BS_SEARCH_WEIGHT_REF', '10' ),
		'description_short' => array( 'BS_SEARCH_WEIGHT_SHORTDESC', '1' ),
		'description'       => array( 'BS_SEARCH_WEIGHT_DESC', '1' ),
		'category'          => array( 'BS_SEARCH_WEIGHT_CNAME', '3' ),
		'manufacturer'      => array( 'BS_SEARCH_WEIGHT_MNAME', '3' ),
		'tag'               => array( 'BS_SEARCH_WEIGHT_TAG', '4' ),
		'attribute'         => array( 'BS_SEARCH_WEIGHT_ATTRIBUTE', '2' ),
		'feature'           => array( 'BS_SEARCH_WEIGHT_FEATURE', '2' ),
	);

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     Database.
	 * @param Configuration $config Store settings.
	 */
	public function __construct( private readonly wpdb $db, private readonly Configuration $config ) {}

	/**
	 * Ids of the products matching a query, best first. With "Find close matches", a query without exact results is
	 * searched again allowing a letter or two of difference.
	 *
	 * @param string $query What the visitor typed.
	 * @return int[]
	 */
	public function ids( string $query ): array {
		$scorer = $this->scorer();
		$words  = $scorer->words( $query );
		if ( array() === $words || array() === $scorer->fields() ) {
			return array();
		}
		$ids = $this->ranked( $scorer, $query, $words, false );
		if ( array() === $ids && '1' === $this->config->get( 'BS_SEARCH_SIMILAR', '0' ) ) {
			$ids = $this->ranked( $scorer, $query, $words, true );
		}

		return $ids;
	}

	/**
	 * Scores the candidates and returns the matching ids, best first (newest first between equals).
	 *
	 * @param SearchScorer $scorer Rules.
	 * @param string       $query  Query.
	 * @param string[]     $words  Words searched.
	 * @param bool         $close  Close matches.
	 * @return int[]
	 */
	private function ranked( SearchScorer $scorer, string $query, array $words, bool $close ): array {
		$scores = array();
		foreach ( $this->texts( $this->candidates( $scorer->like_terms( $query, $close ), $scorer->fields() ), $scorer->fields() ) as $id => $fields ) {
			$score = $scorer->score( $fields, $words, $close );
			if ( $score > 0 ) {
				$scores[ $id ] = $score;
			}
		}
		arsort( $scores );

		return array_keys( $scores );
	}

	/**
	 * Rules from the settings and the enabled aliases.
	 */
	private function scorer(): SearchScorer {
		$weights = array();
		foreach ( self::WEIGHTS as $field => $setting ) {
			$weights[ $field ] = (int) $this->config->get( $setting[0], $setting[1] );
		}
		// shortcut: every enabled alias is read for each search; fine for hundreds of aliases, cache them past that.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT alias, search FROM %i WHERE active = 1', $this->table( 'alias' ) ), ARRAY_A );

		return new SearchScorer(
			array(
				'weights'     => $weights,
				'min_length'  => (int) $this->config->get( 'BS_SEARCH_MINWORDLEN', '3' ),
				'blacklist'   => (string) $this->config->get( 'BS_SEARCH_BLACKLIST', '' ),
				'within_word' => '1' === $this->config->get( 'BS_SEARCH_START', '0' ),
				'exact_end'   => '1' === $this->config->get( 'BS_SEARCH_END', '0' ),
			),
			array_column( $this->rows( $rows ), 'search', 'alias' )
		);
	}

	/**
	 * Searchable products containing one of the terms in a searched field, newest first.
	 *
	 * @param string[] $terms  Texts from SearchScorer::like_terms().
	 * @param string[] $fields Fields searched.
	 * @return int[]
	 */
	private function candidates( array $terms, array $fields ): array {
		if ( array() === $terms ) {
			return array();
		}
		$or     = array();
		$params = array( $this->table( 'product' ) );
		foreach ( $terms as $term ) {
			$like = '%' . $this->db->esc_like( $term ) . '%';
			foreach ( $fields as $field ) {
				list( $sql, $tables ) = $this->condition( $field );
				$or[]                 = $sql;
				$params               = array_merge( $params, array_map( fn( string $table ): string => '' === $table ? $like : $this->table( $table ), $tables ) );
			}
		}
		list( $stock, $stock_params ) = $this->stock_condition();
		$where                        = "p.active = 1 AND p.visibility IN ('both', 'search') AND (" . implode( ' OR ', $or ) . "){$stock}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $where holds only placeholders and fixed text.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT p.id_product FROM %i p WHERE {$where} ORDER BY p.id_product DESC LIMIT %d", ...array( ...$params, ...$stock_params, self::MAX_CANDIDATES ) ), ARRAY_A );

		return array_map( 'intval', array_column( $this->rows( $rows ), 'id_product' ) );
	}

	/**
	 * SQL telling whether a product's field contains the term. Each placeholder value is a table name, or '' for the
	 * LIKE pattern of the term.
	 *
	 * @param string $field SearchScorer field.
	 * @return array{0:string,1:string[]}
	 */
	private function condition( string $field ): array {
		return match ( $field ) {
			// Also the reference without its dashes, dots and underscores, as the visitor may type "demo5" for "demo_5".
			'reference'    => array( "(p.reference LIKE %s OR p.supplier_reference LIKE %s OR p.ean13 LIKE %s OR p.upc LIKE %s OR REPLACE(REPLACE(REPLACE(p.reference, '-', ''), '_', ''), '.', '') LIKE %s OR EXISTS (SELECT 1 FROM %i pa WHERE pa.id_product = p.id_product AND (pa.reference LIKE %s OR pa.supplier_reference LIKE %s OR pa.ean13 LIKE %s OR pa.upc LIKE %s)))", array( '', '', '', '', '', 'product_attribute', '', '', '', '' ) ),
			'category'     => array( 'EXISTS (SELECT 1 FROM %i cp JOIN %i c ON c.id_category = cp.id_category WHERE cp.id_product = p.id_product AND c.name LIKE %s)', array( 'category_product', 'category', '' ) ),
			'manufacturer' => array( 'EXISTS (SELECT 1 FROM %i m WHERE m.id_manufacturer = p.id_manufacturer AND m.name LIKE %s)', array( 'manufacturer', '' ) ),
			'tag'          => array( 'EXISTS (SELECT 1 FROM %i pt JOIN %i t ON t.id_tag = pt.id_tag WHERE pt.id_product = p.id_product AND t.name LIKE %s)', array( 'product_tag', 'tag', '' ) ),
			'attribute'    => array( 'EXISTS (SELECT 1 FROM %i pa JOIN %i pac ON pac.id_product_attribute = pa.id_product_attribute JOIN %i a ON a.id_attribute = pac.id_attribute WHERE pa.id_product = p.id_product AND a.name LIKE %s)', array( 'product_attribute', 'product_attribute_combination', 'attribute', '' ) ),
			'feature'      => array( 'EXISTS (SELECT 1 FROM %i fp JOIN %i fv ON fv.id_feature_value = fp.id_feature_value WHERE fp.id_product = p.id_product AND fv.value LIKE %s)', array( 'feature_product', 'feature_value', '' ) ),
			// name, description_short, description: columns of the product.
			default        => array( 'p.' . $field . ' LIKE %s', array( '' ) ),
		};
	}

	/**
	 * "Only products in stock" with the store's stock rules: a product can be ordered when it has stock, or when its
	 * out-of-stock setting (or the store default, BS_ORDER_OUT_OF_STOCK) allows orders. Off without stock management.
	 *
	 * @return array{0:string,1:array<int,int|string>} SQL to append, values.
	 */
	private function stock_condition(): array {
		if ( '1' !== $this->config->get( 'BS_SEARCH_INSTOCK', '0' ) || '1' !== $this->config->get( 'BS_STOCK_MANAGEMENT', '1' ) ) {
			return array( '', array() );
		}
		$default_allows = '1' === $this->config->get( 'BS_ORDER_OUT_OF_STOCK', '0' );
		$table          = $this->table( 'stock_available' );
		// shortcut: any shop's stock row counts; restrict to the current shop's row once stores keep separate stock per shop.
		$sql = ' AND (EXISTS (SELECT 1 FROM %i sa WHERE sa.id_product = p.id_product AND sa.id_product_attribute = 0 AND (sa.quantity > 0 OR sa.out_of_stock = %d OR sa.out_of_stock = %d))';
		if ( $default_allows ) {
			// Without a stock row the product follows the store default.
			return array( $sql . ' OR NOT EXISTS (SELECT 1 FROM %i sn WHERE sn.id_product = p.id_product AND sn.id_product_attribute = 0))', array( $table, StockService::OUT_OF_STOCK_ALLOW, StockService::OUT_OF_STOCK_DEFAULT, $table ) );
		}

		return array( $sql . ')', array( $table, StockService::OUT_OF_STOCK_ALLOW, StockService::OUT_OF_STOCK_ALLOW ) );
	}

	/**
	 * Text of each searched field of some products.
	 *
	 * @param int[]    $ids    Product ids.
	 * @param string[] $fields Fields searched.
	 * @return array<int,array<string,string>> Product id => field => text, in the order of $ids.
	 */
	private function texts( array $ids, array $fields ): array {
		if ( array() === $ids ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only placeholders.
		$rows  = $this->rows( $this->db->get_results( $this->db->prepare( "SELECT id_product, name, CONCAT_WS(' ', reference, supplier_reference, ean13, upc) AS reference, description_short, description FROM %i WHERE id_product IN ({$in})", $this->table( 'product' ), ...$ids ), ARRAY_A ) );
		$texts = array_fill_keys( $ids, array() );
		foreach ( $rows as $row ) {
			$texts[ (int) $row['id_product'] ] = array_map( 'strval', $row );
		}
		foreach ( array_intersect( array( 'reference', 'category', 'manufacturer', 'tag', 'attribute', 'feature' ), $fields ) as $field ) {
			list( $sql, $tables ) = $this->linked_sql( $field );
			$params               = array_merge( array_map( fn( string $table ): string => $this->table( $table ), $tables ), $ids );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom tables; $sql is fixed text with placeholders.
			foreach ( $this->rows( $this->db->get_results( $this->db->prepare( "{$sql} IN ({$in})", ...$params ), ARRAY_A ) ) as $row ) {
				$id                     = (int) $row['id_product'];
				$texts[ $id ][ $field ] = ( $texts[ $id ][ $field ] ?? '' ) . ' ' . (string) $row['t'];
			}
		}

		return $texts;
	}

	/**
	 * Query (without its final "IN (…)") reading the text of a field kept outside the product row.
	 *
	 * @param string $field Field.
	 * @return array{0:string,1:string[]} SQL, tables of its %i placeholders.
	 */
	private function linked_sql( string $field ): array {
		return match ( $field ) {
			'reference'    => array( "SELECT id_product, CONCAT_WS(' ', reference, supplier_reference, ean13, upc) AS t FROM %i WHERE id_product", array( 'product_attribute' ) ),
			'category'     => array( 'SELECT cp.id_product, c.name AS t FROM %i cp JOIN %i c ON c.id_category = cp.id_category WHERE cp.id_product', array( 'category_product', 'category' ) ),
			'manufacturer' => array( 'SELECT p.id_product, m.name AS t FROM %i p JOIN %i m ON m.id_manufacturer = p.id_manufacturer WHERE p.id_product', array( 'product', 'manufacturer' ) ),
			'tag'          => array( 'SELECT pt.id_product, t.name AS t FROM %i pt JOIN %i t ON t.id_tag = pt.id_tag WHERE pt.id_product', array( 'product_tag', 'tag' ) ),
			'attribute'    => array( 'SELECT DISTINCT pa.id_product, a.name AS t FROM %i pa JOIN %i pac ON pac.id_product_attribute = pa.id_product_attribute JOIN %i a ON a.id_attribute = pac.id_attribute WHERE pa.id_product', array( 'product_attribute', 'product_attribute_combination', 'attribute' ) ),
			default        => array( 'SELECT DISTINCT fp.id_product, fv.value AS t FROM %i fp JOIN %i fv ON fv.id_feature_value = fp.id_feature_value WHERE fp.id_product', array( 'feature_product', 'feature_value' ) ),
		};
	}

	/**
	 * Full table name.
	 *
	 * @param string $table Table without prefix.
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
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed search must leave a trace.
			error_log( '[bs-store] Product search failed: ' . $this->db->last_error );
		}

		return array();
	}
}
