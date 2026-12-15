<?php
/**
 * Link tables between two models (category ↔ customer group, carrier ↔ zone, product ↔ category, …).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Model;

/**
 * A link table has two id columns and nothing else that this class writes.
 */
final class Association {

	/**
	 * Ids linked to a row.
	 *
	 * @param string $table       Table name without prefix, e.g. category_group.
	 * @param string $own_column  Column holding the row's id.
	 * @param int    $own_id      The row's id.
	 * @param string $link_column Column holding the linked ids.
	 * @return int[]
	 */
	public static function ids( string $table, string $own_column, int $own_id, string $link_column ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i = %d', $link_column, $wpdb->prefix . 'bs_store_' . $table, $own_column, $own_id ) );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Replaces the links of a row.
	 *
	 * @param string $table       Table name without prefix.
	 * @param string $own_column  Column holding the row's id.
	 * @param int    $own_id      The row's id.
	 * @param string $link_column Column holding the linked ids.
	 * @param int[]  $link_ids    New linked ids.
	 */
	public static function replace( string $table, string $own_column, int $own_id, string $link_column, array $link_ids ): bool {
		global $wpdb;
		$full = $wpdb->prefix . 'bs_store_' . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $wpdb->delete( $full, array( $own_column => $own_id ), array( '%d' ) );
		foreach ( array_unique( array_filter( array_map( 'absint', $link_ids ) ) ) as $link_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = false !== $wpdb->insert(
				$full,
				array(
					$own_column  => $own_id,
					$link_column => $link_id,
				),
				array( '%d', '%d' )
			) && $done;
		}
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Saving links in ' . $full . ' failed: ' . $wpdb->last_error );
		}

		return $done;
	}
}
