<?php
/**
 * Old id in the source shop → id in our tables, kept in bs_store_import_map.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

use wpdb;

/**
 * One row per copied row (and per WordPress user or media file the import made): source, entity, old_id, new_id,
 * created (1 = made by the import, removed by Undo), previous (our row before the import changed it, put back by Undo).
 * A second import of the same source finds its rows here and updates them. Ids are strings: a link row's key is JSON.
 */
final class IdMap {

	/** @var array<string,array<string,string>> entity => old => new, loaded per entity on first use */
	private array $cache;

	/**
	 * Constructor.
	 *
	 * @param wpdb|null                          $db      WordPress database object; null keeps the map in memory (tests).
	 * @param string                             $source  Source shop key.
	 * @param array<string,array<string,string>> $preload Known ids.
	 */
	public function __construct(
		private readonly ?wpdb $db,
		private readonly string $source,
		array $preload = array()
	) {
		$this->cache = $preload;
	}

	/**
	 * Table name.
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bs_store_import_map';
	}

	/**
	 * Our id of a source row, null when it was not copied.
	 *
	 * @param string $entity Table name without prefix (or wp_user, media).
	 * @param string $old    Source id.
	 */
	public function get( string $entity, string $old ): ?string {
		if ( ! isset( $this->cache[ $entity ] ) ) {
			$this->cache[ $entity ] = $this->load( $entity );
		}

		return $this->cache[ $entity ][ $old ] ?? null;
	}

	/**
	 * Records a copied row.
	 *
	 * @param string                   $entity   Entity.
	 * @param string                   $old      Source id.
	 * @param string                   $new_id   Our id.
	 * @param bool                     $created  True when the import added the row.
	 * @param array<string,mixed>|null $previous Our row before the import changed it.
	 */
	public function add( string $entity, string $old, string $new_id, bool $created, ?array $previous = null ): bool {
		$this->get( $entity, $old );
		$this->cache[ $entity ][ $old ] = $new_id;
		if ( null === $this->db ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->replace(
			self::table(),
			array(
				'source'   => $this->source,
				'entity'   => $entity,
				'old_id'   => $old,
				'new_id'   => $new_id,
				'created'  => $created ? 1 : 0,
				'previous' => null === $previous ? null : wp_json_encode( $previous ),
			)
		);
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Shop import: recording ' . $entity . ' ' . $old . ' failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * The stored ids of an entity.
	 *
	 * @param string $entity Entity.
	 * @return array<string,string>
	 */
	private function load( string $entity ): array {
		if ( null === $this->db ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; read once per entity and request.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT old_id, new_id FROM %i WHERE source = %s AND entity = %s', self::table(), $this->source, $entity ), ARRAY_A );

		return is_array( $rows ) ? array_column( $rows, 'new_id', 'old_id' ) : array();
	}
}
