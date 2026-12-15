<?php
/**
 * Takes an import back: removes what it created and puts back what it changed, newest first.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

use wpdb;

/**
 * Works from bs_store_import_map in chunks; each handled map row is deleted, so a stopped undo can go on.
 */
final class Undo {

	/** Map rows per request. */
	public const CHUNK = 300;

	/**
	 * Constructor.
	 *
	 * @param wpdb   $db     WordPress database object.
	 * @param string $source Source shop key.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly string $source
	) {}

	/**
	 * What to do for a map row: [delete, table, key] | [restore, table, row] | [user|media, '', [ID => id]] | [none, '', []].
	 *
	 * @param array<string,mixed> $map_row Row of the map table.
	 * @return array{0:string,1:string,2:array<string,mixed>}
	 */
	public static function action( array $map_row ): array {
		$entity  = (string) $map_row['entity'];
		$new     = (string) $map_row['new_id'];
		$created = 1 === (int) $map_row['created'];
		if ( $created && in_array( $entity, array( 'wp_user', 'media' ), true ) ) {
			return array( 'wp_user' === $entity ? 'user' : 'media', '', array( 'ID' => (int) $new ) );
		}
		if ( Plan::index( $entity ) < 0 ) {
			return array( 'none', '', array() );
		}
		if ( $created ) {
			$key = str_starts_with( $new, '{' ) ? json_decode( $new, true ) : array( Plan::pk_of( $entity ) => (int) $new );
			return is_array( $key ) && array() !== $key ? array( 'delete', $entity, $key ) : array( 'none', '', array() );
		}
		$previous = is_string( $map_row['previous'] ) ? json_decode( $map_row['previous'], true ) : null;

		return is_array( $previous ) && array() !== $previous ? array( 'restore', $entity, $previous ) : array( 'none', '', array() );
	}

	/**
	 * Undoes the next chunk.
	 *
	 * @return array{done:bool,handled:int,failed:int}
	 */
	public function run_chunk(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows   = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE source = %s ORDER BY id_import_map DESC LIMIT %d', IdMap::table(), $this->source, self::CHUNK ), ARRAY_A );
		$rows   = is_array( $rows ) ? $rows : array();
		$failed = 0;
		foreach ( $rows as $row ) {
			if ( ! $this->apply( self::action( $row ) ) ) {
				++$failed;
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed undo must leave a trace.
				error_log( '[bs-store] Shop import undo: ' . $row['entity'] . ' ' . $row['new_id'] . ' could not be taken back: ' . $this->db->last_error );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$this->db->delete( IdMap::table(), array( 'id_import_map' => (int) $row['id_import_map'] ) );
		}

		return array(
			'done'    => count( $rows ) < self::CHUNK,
			'handled' => count( $rows ),
			'failed'  => $failed,
		);
	}

	/**
	 * Carries out one action.
	 *
	 * @param array{0:string,1:string,2:array<string,mixed>} $action Action.
	 */
	private function apply( array $action ): bool {
		[ $type, $table, $data ] = $action;
		$full                    = $this->db->prefix . 'bs_store_' . $table;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		switch ( $type ) {
			case 'delete':
				return false !== $this->db->delete( $full, $data );
			case 'restore':
				$pk = Plan::pk_of( $table );
				return isset( $data[ $pk ] ) && false !== $this->db->update( $full, $data, array( $pk => $data[ $pk ] ) );
			case 'user':
				require_once ABSPATH . 'wp-admin/includes/user.php';
				return ! get_userdata( $data['ID'] ) || wp_delete_user( $data['ID'] );
			case 'media':
				return ! get_post( $data['ID'] ) || false !== wp_delete_attachment( $data['ID'], true );
			default:
				return true;
		}
		// phpcs:enable
	}
}
