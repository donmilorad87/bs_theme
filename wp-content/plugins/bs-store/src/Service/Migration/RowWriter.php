<?php
/**
 * Writes one shaped row into our table: updates the row copied before, the matching row we already have, or adds it.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

use wpdb;

/**
 * Every row it adds, and every existing row it changes for the first time (with its values before), goes into the
 * id map, so a second run updates and Undo can take the import back.
 */
final class RowWriter {

	/** @var array<string,array{columns:string[],key:string[]}> our columns and primary key per table, read once per request */
	private static array $schema = array();

	/**
	 * Constructor.
	 *
	 * @param wpdb  $db       WordPress database object.
	 * @param IdMap $map      Id map.
	 * @param bool  $keep_ids Give an added row its source id when that id is free.
	 * @param bool  $dry      Dry run: only tell what would happen.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly IdMap $map,
		private readonly bool $keep_ids,
		private readonly bool $dry
	) {}

	/**
	 * Columns and primary key of our table (empty when the table does not exist).
	 *
	 * @param string $table Table name without prefix.
	 * @return array{columns:string[],key:string[],not_null:string[]}
	 */
	public function schema( string $table ): array {
		if ( ! isset( self::$schema[ $table ] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- reads the table layout once per request.
			$rows                   = $this->db->get_results( $this->db->prepare( 'SHOW COLUMNS FROM %i', $this->full( $table ) ), ARRAY_A );
			$rows                   = is_array( $rows ) ? $rows : array();
			self::$schema[ $table ] = array(
				'columns'  => array_column( $rows, 'Field' ),
				'key'      => array_column( array_filter( $rows, static fn( array $row ): bool => 'PRI' === $row['Key'] ), 'Field' ),
				'not_null' => array_column( array_filter( $rows, static fn( array $row ): bool => 'NO' === $row['Null'] ), 'Field' ),
			);
		}

		return self::$schema[ $table ];
	}

	/**
	 * Writes a row.
	 *
	 * @param string              $table Table name without prefix.
	 * @param array<string,mixed> $row   Shaped row, own key still the source id.
	 * @param string[]            $match_columns Columns that find a row we already have.
	 * @return array{0:string,1:array<string,mixed>} created | updated | skipped, and our key of the row.
	 */
	public function write( string $table, array $row, array $match_columns ): array {
		$key = $this->schema( $table )['key'];
		// The source keeps NULL where our column is NOT NULL with a default (image cover, …): the default is used.
		foreach ( $row as $column => $value ) {
			if ( null === $value && in_array( $column, $this->schema( $table )['not_null'], true ) ) {
				unset( $row[ $column ] );
			}
		}
		$pk = Plan::pk_of( $table );
		if ( array( $pk ) === $key && isset( $row[ $pk ] ) ) {
			return $this->write_entity( $table, $pk, $row, $match_columns );
		}
		$where = array_intersect_key( $row, array_flip( $key ) );
		if ( count( $where ) !== count( $key ) || array() === $key ) {
			return array( 'skipped', array() );
		}
		if ( $this->exists( $table, $where ) ) {
			$data = array_diff_key( $row, $where );
			return array( $this->dry || array() === $data || $this->update( $table, $data, $where ) ? 'updated' : 'skipped', $where );
		}
		if ( $this->dry ) {
			return array( 'created', $where );
		}
		$json = (string) wp_json_encode( $where );

		return $this->insert( $table, $row ) && $this->map->add( $table, $json, $json, true ) ? array( 'created', $where ) : array( 'skipped', array() );
	}

	/**
	 * Writes a row with its own id.
	 *
	 * @param string              $table Table.
	 * @param string              $pk    Primary key.
	 * @param array<string,mixed> $row   Row.
	 * @param string[]            $match_columns Match columns.
	 * @return array{0:string,1:array<string,mixed>}
	 */
	private function write_entity( string $table, string $pk, array $row, array $match_columns ): array {
		$old  = (string) $row[ $pk ];
		$data = $row;
		unset( $data[ $pk ] );
		$new = $this->map->get( $table, $old );
		if ( null !== $new && $this->exists( $table, array( $pk => $new ) ) ) {
			return array( $this->dry || $this->update( $table, $data, array( $pk => $new ) ) ? 'updated' : 'skipped', array( $pk => $new ) );
		}
		$found = $this->find_match( $table, $row, $match_columns );
		if ( null !== $found ) {
			if ( ! $this->dry ) {
				$this->map->add( $table, $old, (string) $found[ $pk ], false, $found );
				$this->update( $table, $data, array( $pk => $found[ $pk ] ) );
			}
			return array( 'updated', array( $pk => $found[ $pk ] ) );
		}
		if ( $this->keep_ids && ctype_digit( $old ) && ! $this->exists( $table, array( $pk => $old ) ) ) {
			$data[ $pk ] = (int) $old;
		}
		if ( $this->dry ) {
			return array( 'created', array( $pk => $data[ $pk ] ?? 0 ) );
		}
		if ( ! $this->insert( $table, $data ) ) {
			return array( 'skipped', array() );
		}
		$id = (string) ( $data[ $pk ] ?? $this->db->insert_id );
		$this->map->add( $table, $old, $id, true );

		return array( 'created', array( $pk => $id ) );
	}

	/**
	 * Our row with the same values in the match columns (categories: the root and the home category), null if none.
	 *
	 * @param string              $table Table.
	 * @param array<string,mixed> $row   Row.
	 * @param string[]            $match_columns Match columns.
	 * @return array<string,mixed>|null
	 */
	private function find_match( string $table, array $row, array $match_columns ): ?array {
		if ( 'category' === $table ) {
			$match_columns = 0 === (int) ( $row['id_parent'] ?? -1 ) ? array( 'id_parent' ) : ( 1 === (int) ( $row['is_root_category'] ?? 0 ) ? array( 'is_root_category' ) : array() );
		}
		$where = array_intersect_key( $row, array_flip( $match_columns ) );
		if ( array() === $match_columns || count( $where ) !== count( $match_columns ) ) {
			return null;
		}
		$sql  = 'SELECT * FROM %i WHERE ' . implode( ' AND ', array_fill( 0, count( $where ), '%i = %s' ) ) . ' LIMIT 1';
		$args = array( $this->full( $table ) );
		foreach ( $where as $column => $value ) {
			array_push( $args, $column, (string) $value );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table; the query is built from placeholders only.
		$found = $this->db->get_row( $this->db->prepare( $sql, ...$args ), ARRAY_A );

		return is_array( $found ) ? $found : null;
	}

	/**
	 * True when our table has a row with these key values.
	 *
	 * @param string              $table Table.
	 * @param array<string,mixed> $where Key values.
	 */
	private function exists( string $table, array $where ): bool {
		$sql  = 'SELECT 1 FROM %i WHERE ' . implode( ' AND ', array_fill( 0, count( $where ), '%i = %s' ) ) . ' LIMIT 1';
		$args = array( $this->full( $table ) );
		foreach ( $where as $column => $value ) {
			array_push( $args, $column, (string) $value );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table; the query is built from placeholders only.
		return null !== $this->db->get_var( $this->db->prepare( $sql, ...$args ) );
	}

	/**
	 * Adds a row; logs a failure.
	 *
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Row.
	 */
	private function insert( string $table, array $data ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->insert( $this->full( $table ), $data );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Shop import: adding a ' . $table . ' row failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Changes a row; logs a failure.
	 *
	 * @param string              $table Table.
	 * @param array<string,mixed> $data  Values.
	 * @param array<string,mixed> $where Key.
	 */
	public function update( string $table, array $data, array $where ): bool {
		if ( array() === $data ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->update( $this->full( $table ), $data, $where );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Shop import: changing a ' . $table . ' row failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Full table name.
	 *
	 * @param string $table Table name without prefix.
	 */
	private function full( string $table ): string {
		return $this->db->prefix . 'bs_store_' . $table;
	}
}
