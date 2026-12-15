<?php
/**
 * Copies a product with everything attached to it, as the "Duplicate" action of thirty bees does.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use wpdb;

/**
 * The copy keeps the name, is switched off, and gets a free friendly URL and reference (base_1, base_2, …).
 * Images are new rows pointing at the same media-library files.
 */
final class ProductDuplicator {

	/**
	 * Tables copied row by row: table => [ column holding the product id, primary key or '', remapped column or '' ].
	 * A remapped column holds a combination id, replaced by the id of the copied combination.
	 */
	private const TABLES = array(
		'category_product'        => array( 'id_product', '', '' ),
		'accessory'               => array( 'id_product_1', '', '' ),
		'product_tag'             => array( 'id_product', '', '' ),
		'product_attachment'      => array( 'id_product', '', '' ),
		'product_carrier'         => array( 'id_product', '', '' ),
		'pack'                    => array( 'id_product_pack', '', '' ),
		'customization_field'     => array( 'id_product', 'id_customization_field', '' ),
		'product_supplier'        => array( 'id_product', 'id_product_supplier', 'id_product_attribute' ),
		'specific_price'          => array( 'id_product', 'id_specific_price', 'id_product_attribute' ),
		'specific_price_priority' => array( 'id_product', 'id_specific_price_priority', '' ),
		'stock_available'         => array( 'id_product', 'id_stock_available', 'id_product_attribute' ),
		'product_download'        => array( 'id_product', 'id_product_download', '' ),
	);

	/**
	 * False once a write failed during the current copy.
	 *
	 * @var bool
	 */
	private bool $complete = true;

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Copies a product.
	 *
	 * @param int $id Product to copy.
	 * @return array{id:int,complete:bool} Id of the copy (0 when the product could not be copied) and whether every attached row was copied.
	 */
	public function duplicate( int $id ): array {
		$this->complete = true;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_product = %d', $this->table( 'product' ), $id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return array(
				'id'       => 0,
				'complete' => false,
			);
		}
		$new = $this->insert_product( $row );
		if ( 0 === $new ) {
			return array(
				'id'       => 0,
				'complete' => false,
			);
		}

		$images       = $this->copy( 'image', 'id_product', $id, $new, 'id_image' );
		$combinations = $this->copy( 'product_attribute', 'id_product', $id, $new, 'id_product_attribute' );
		foreach ( $combinations as $old_combination => $new_combination ) {
			$this->copy( 'product_attribute_combination', 'id_product_attribute', $old_combination, $new_combination );
			$this->copy( 'product_attribute_image', 'id_product_attribute', $old_combination, $new_combination, '', array( 'id_image' => $images ) );
		}
		$default = $combinations[ (int) ( $row['cache_default_attribute'] ?? 0 ) ] ?? 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; the copied row still points at the original's default combination.
		if ( false === $this->db->update( $this->table( 'product' ), array( 'cache_default_attribute' => $default ), array( 'id_product' => $new ), array( '%d' ), array( '%d' ) ) ) {
			$this->log( 'product' );
		}
		$this->copy_features( $id, $new );
		foreach ( self::TABLES as $table => $spec ) {
			$this->copy( $table, $spec[0], $id, $new, $spec[1], '' === $spec[2] ? array() : array( $spec[2] => $combinations ) );
		}

		return array(
			'id'       => $new,
			'complete' => $this->complete,
		);
	}

	/**
	 * Friendly URL not used by any product: the base itself, else base_1, base_2, …
	 *
	 * @param string   $rewrite Friendly URL of the original (a trailing _N is dropped first).
	 * @param string[] $taken   Friendly URLs in use that start with the base.
	 */
	public static function free_rewrite( string $rewrite, array $taken ): string {
		$base      = self::base( $rewrite );
		$taken     = array_flip( $taken );
		$candidate = $base;
		$limit     = count( $taken );
		// At most $limit candidates can be in use, so this ends within $limit + 1 steps.
		for ( $i = 1; $i <= $limit && isset( $taken[ $candidate ] ); $i++ ) {
			$candidate = $base . '_' . $i;
		}

		return $candidate;
	}

	/**
	 * Next reference of a family: base_N with N one above the highest in use; empty stays empty.
	 *
	 * @param string   $reference Reference of the original (a trailing _N is dropped first).
	 * @param string[] $taken     References in use that start with the base and an underscore.
	 */
	public static function next_reference( string $reference, array $taken ): string {
		$base = self::base( $reference );
		if ( '' === $base ) {
			return '';
		}
		$max = 0;
		foreach ( $taken as $used ) {
			if ( 1 === preg_match( '/^' . preg_quote( $base, '/' ) . '_([0-9]+)$/', (string) $used, $match ) ) {
				$max = max( $max, (int) $match[1] );
			}
		}

		return $base . '_' . ( $max + 1 );
	}

	/**
	 * A friendly URL or reference without its copy number.
	 *
	 * @param string $identifier Friendly URL or reference.
	 */
	private static function base( string $identifier ): string {
		return (string) preg_replace( '/_[0-9]+$/', '', $identifier );
	}

	/**
	 * Inserts the copied product row, switched off, with a free friendly URL and the next reference.
	 *
	 * @param array<string,mixed> $row Row of the original.
	 * @return int New id, 0 on failure.
	 */
	private function insert_product( array $row ): int {
		$table = $this->table( 'product' );
		$base  = self::base( (string) $row['link_rewrite'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rewrites = $this->db->get_results( $this->db->prepare( 'SELECT DISTINCT link_rewrite FROM %i WHERE link_rewrite LIKE %s', $table, $this->db->esc_like( $base ) . '%' ), ARRAY_A );
		$taken    = array();
		if ( '' !== self::base( (string) $row['reference'] ) ) {
			$like = $this->db->esc_like( self::base( (string) $row['reference'] ) . '_' ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
			$taken = $this->db->get_results( $this->db->prepare( 'SELECT reference FROM %i WHERE reference LIKE %s UNION SELECT reference FROM %i WHERE reference LIKE %s', $table, $like, $this->table( 'product_attribute' ), $like ), ARRAY_A );
		}

		unset( $row['id_product'] );
		$now                 = current_time( 'mysql' );
		$row['active']       = 0;
		$row['indexed']      = 0;
		$row['date_add']     = $now;
		$row['date_upd']     = $now;
		$row['link_rewrite'] = self::free_rewrite( (string) $row['link_rewrite'], array_column( is_array( $rewrites ) ? $rewrites : array(), 'link_rewrite' ) );
		$row['reference']    = self::next_reference( (string) $row['reference'], array_column( is_array( $taken ) ? $taken : array(), 'reference' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( false === $this->db->insert( $table, $row ) ) {
			$this->log( 'product' );
			return 0;
		}

		return (int) $this->db->insert_id;
	}

	/**
	 * Copies the feature links; a value typed on the original is copied too, so each product keeps its own.
	 *
	 * @param int $old  Original product.
	 * @param int $copy Copy.
	 */
	private function copy_features( int $old, int $copy ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom tables.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT fp.id_feature, fp.id_feature_value, fv.value, fv.custom FROM %i fp JOIN %i fv ON fv.id_feature_value = fp.id_feature_value WHERE fp.id_product = %d', $this->table( 'feature_product' ), $this->table( 'feature_value' ), $old ), ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$value_id = (int) $row['id_feature_value'];
			if ( 1 === (int) $row['custom'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				$added    = $this->db->insert(
					$this->table( 'feature_value' ),
					array(
						'id_feature' => (int) $row['id_feature'],
						'value'      => (string) $row['value'],
						'custom'     => 1,
					)
				);
				$value_id = false === $added ? 0 : (int) $this->db->insert_id;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			if ( 0 === $value_id || false === $this->db->insert(
				$this->table( 'feature_product' ),
				array(
					'id_feature'       => (int) $row['id_feature'],
					'id_product'       => $copy,
					'id_feature_value' => $value_id,
				)
			) ) {
				$this->log( 'feature_product' );
			}
		}
	}

	/**
	 * Copies the rows of a table that belong to one owner.
	 *
	 * @param string                       $table   Table without prefix.
	 * @param string                       $owner   Column holding the owner's id.
	 * @param int                          $old     Original owner.
	 * @param int                          $copy    New owner.
	 * @param string                       $primary Auto-increment key ('' for a link table).
	 * @param array<string,array<int,int>> $remap   Column => old id => new id.
	 * @return array<int,int> Old primary key => new one.
	 */
	private function copy( string $table, string $owner, int $old, int $copy, string $primary = '', array $remap = array() ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE %i = %d', $this->table( $table ), $owner, $old ), ARRAY_A );
		$map  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$old_key = '' === $primary ? 0 : (int) $row[ $primary ];
			unset( $row[ $primary ] );
			$row[ $owner ] = $copy;
			foreach ( $remap as $column => $ids ) {
				if ( isset( $row[ $column ], $ids[ (int) $row[ $column ] ] ) ) {
					$row[ $column ] = $ids[ (int) $row[ $column ] ];
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			if ( false === $this->db->insert( $this->table( $table ), $row ) ) {
				$this->log( $table );
				continue;
			}
			if ( '' !== $primary ) {
				$map[ $old_key ] = (int) $this->db->insert_id;
			}
		}

		return $map;
	}

	/**
	 * Notes a failed write.
	 *
	 * @param string $table Table without prefix.
	 */
	private function log( string $table ): void {
		$this->complete = false;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
		error_log( '[bs-store] Copying a product: writing to ' . $table . ' failed: ' . $this->db->last_error );
	}

	/**
	 * Full name of a store table.
	 *
	 * @param string $table Table name without prefix.
	 */
	private function table( string $table ): string {
		return $this->db->prefix . 'bs_store_' . $table;
	}
}
