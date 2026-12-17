<?php
/**
 * RequestStore — the `bs_gdpr_requests` and `bs_gdpr_request_events` tables.
 * Only reads and writes; the rules are in RequestService.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class RequestStore {

	public const MAX_ROWS = 500;

	/**
	 * @param array<string,mixed> $row Column => value.
	 * @return int New id, 0 on failure.
	 */
	public function insert( array $row ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
		if ( false === $wpdb->insert( GdprSchema::table( 'requests' ), $row ) ) {
			GdprSchema::log_write_failure( 'insert', GdprSchema::table( 'requests' ) );
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string,mixed> $fields Column => value.
	 */
	public function update( int $id, array $fields ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom theme table.
		$updated = $wpdb->update( GdprSchema::table( 'requests' ), $fields, array( 'id' => $id ) );
		if ( false === $updated ) {
			GdprSchema::log_write_failure( 'update', GdprSchema::table( 'requests' ), $id );
		}

		return false !== $updated;
	}

	/**
	 * Conditional update: changes the request only while it is still
	 * unverified with this token, so of two concurrent clicks only one wins.
	 *
	 * @param array<string,mixed> $fields Column => value.
	 * @return bool True when exactly this call changed the row.
	 */
	public function claim_verification( int $id, string $token_hash, array $fields ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom theme table; $wpdb->update() prepares the values.
		$updated = $wpdb->update(
			GdprSchema::table( 'requests' ),
			$fields,
			array(
				'id'                => $id,
				'status'            => 'unverified',
				'verify_token_hash' => $token_hash,
			)
		);
		if ( false === $updated ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed verification must leave a trace; the id only (SQL errors can carry values).
			error_log( 'Blazing Sun GDPR: request ' . $id . ' not verified: database error.' );
		}

		return 1 === $updated;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = GdprSchema::table( 'requests' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find_by_token_hash( string $hash ): ?array {
		global $wpdb;
		$table = GdprSchema::table( 'requests' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE verify_token_hash = %s LIMIT 1", $hash ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Requests, newest first.
	 *
	 * @param array{status?:string,type?:string,user_id?:int,statuses?:array<int,string>} $filters Exact matches.
	 * @return array<int,array<string,mixed>>
	 */
	public function list( array $filters, int $limit = self::MAX_ROWS ): array {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		foreach ( array( 'status', 'type' ) as $column ) {
			if ( ! empty( $filters[ $column ] ) ) {
				$where[] = $column . ' = %s';
				$args[]  = $filters[ $column ];
			}
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$args[]  = $filters['user_id'];
		}
		if ( ! empty( $filters['statuses'] ) ) {
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $filters['statuses'] ), '%s' ) ) . ')';
			$args    = array_merge( $args, $filters['statuses'] );
		}
		$args[] = min( max( 1, $limit ), self::MAX_ROWS );
		$table  = GdprSchema::table( 'requests' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom theme table; WHERE parts are fixed strings with placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d', $args ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	public function add_event( int $request_id, string $actor, string $event, string $note = '' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
		$wpdb->insert(
			GdprSchema::table( 'request_events' ),
			array(
				'request_id' => $request_id,
				'actor'      => $actor,
				'event'      => $event,
				'note'       => $note,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
	}

	/**
	 * @return array<int,array<string,string>> Oldest first.
	 */
	public function events( int $request_id ): array {
		global $wpdb;
		$table = GdprSchema::table( 'request_events' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE request_id = %d ORDER BY id ASC LIMIT %d", $request_id, self::MAX_ROWS ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes requests in one of the statuses last changed before a date, with their events.
	 *
	 * @param array<int,string> $statuses Statuses to delete.
	 * @return int Requests deleted.
	 */
	public function delete_before( array $statuses, string $before ): int {
		global $wpdb;
		$requests = GdprSchema::table( 'requests' );
		$events   = GdprSchema::table( 'request_events' );
		$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$args     = array_merge( $statuses, array( $before ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom theme tables; the IN list holds placeholders only.
		$wpdb->query( $wpdb->prepare( "DELETE e FROM {$events} e INNER JOIN {$requests} r ON r.id = e.request_id WHERE r.status IN ({$in}) AND r.updated_at < %s", $args ) );
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$requests} WHERE status IN ({$in}) AND updated_at < %s", $args ) );
		// phpcs:enable

		return $deleted;
	}
}
