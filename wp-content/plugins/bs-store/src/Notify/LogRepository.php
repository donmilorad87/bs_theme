<?php
/**
 * Rows of bs_store_notification_log: written by the NotificationService, read by the Log screen and the retry cron.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use wpdb;

/**
 * The payload (message + recipient, for a retry) is kept only while a retry is due; finished rows keep the masked
 * recipient only.
 */
final class LogRepository {

	/** Statuses (Result statuses + retrying). */
	public const STATUSES = array( 'sent', 'failed', 'skipped', 'retrying' );

	/**
	 * Constructor.
	 *
	 * @param wpdb $db      WordPress database object.
	 * @param int  $shop_id Current shop.
	 */
	public function __construct( private readonly wpdb $db, private readonly int $shop_id = 1 ) {}

	/**
	 * Table name.
	 */
	public function table(): string {
		return $this->db->prefix . 'bs_store_notification_log';
	}

	/**
	 * Inserts a row, or updates the row named by 'id'.
	 *
	 * @param array<string,mixed> $row Columns (retry_at as Unix time or null, payload as array or null).
	 * @return int Row id, 0 on failure.
	 */
	public function write( array $row ): int {
		$id = (int) ( $row['id'] ?? 0 );
		unset( $row['id'] );
		if ( array_key_exists( 'retry_at', $row ) ) {
			$row['retry_at'] = null === $row['retry_at'] ? null : gmdate( 'Y-m-d H:i:s', (int) $row['retry_at'] );
		}
		if ( array_key_exists( 'payload', $row ) ) {
			$row['payload'] = null === $row['payload'] ? null : (string) wp_json_encode( $row['payload'] );
		}
		if ( isset( $row['error'] ) ) {
			$row['error'] = mb_substr( (string) $row['error'], 0, 500 );
		}
		$row['date_upd'] = current_time( 'mysql', true );
		if ( 0 === $id ) {
			$row['id_shop']  = $this->shop_id;
			$row['date_add'] = $row['date_upd'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = $this->db->insert( $this->table(), $row );
			$id   = false === $done ? 0 : (int) $this->db->insert_id;
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = $this->db->update( $this->table(), $row, array( 'id_notification_log' => $id ) );
		}
		if ( false === $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost log row must leave a trace.
			error_log( '[bs-store] Writing the notification log failed: ' . $this->db->last_error );
			return 0;
		}

		return $id;
	}

	/**
	 * One row with its payload decoded.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; fresh row.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_notification_log = %d', $this->table(), $id ), ARRAY_A );

		return is_array( $row ) ? self::decode( $row ) : null;
	}

	/**
	 * Rows whose retry is due, oldest first.
	 *
	 * @param int $now   Unix time.
	 * @param int $limit Batch size.
	 * @return array<int,array<string,mixed>>
	 */
	public function due( int $now, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; cron batch.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE status = %s AND retry_at <= %s ORDER BY retry_at ASC LIMIT %d', $this->table(), 'retrying', gmdate( 'Y-m-d H:i:s', $now ), $limit ), ARRAY_A );

		return array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * One page of the log, newest first.
	 *
	 * @param array{channel?:string,status?:string,from?:string,to?:string,object_type?:string,object_id?:int} $filters Filters (dates Y-m-d, UTC).
	 * @param int                                                                                             $paged   Page.
	 * @param int                                                                                             $per     Rows per page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function page( array $filters, int $paged, int $per ): array {
		list( $where, $params ) = $this->where( $filters );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $where holds only placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $this->table(), ...$params ) );
		$rows  = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id_notification_log DESC LIMIT %d OFFSET %d", $this->table(), ...array_merge( $params, array( $per, ( max( 1, $paged ) - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() ),
			'total' => $total,
		);
	}

	/**
	 * Rows of a customer (privacy export / erase).
	 *
	 * @param int $id_customer Customer.
	 * @return array<int,array<string,mixed>>
	 */
	public function of_customer( int $id_customer ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_customer = %d ORDER BY id_notification_log ASC LIMIT 1000', $this->table(), $id_customer ), ARRAY_A );

		return array_map( array( self::class, 'decode' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Erases a customer's rows.
	 *
	 * @param int $id_customer Customer.
	 */
	public function erase_customer( int $id_customer ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE id_customer = %d', $this->table(), $id_customer ) );

		return false === $done ? 0 : (int) $done;
	}

	/**
	 * Deletes rows older than a number of days (cron).
	 *
	 * @param int $days Days kept.
	 */
	public function prune( int $days ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$this->db->query( $this->db->prepare( 'DELETE FROM %i WHERE date_add < %s AND status <> %s', $this->table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), 'retrying' ) );
	}

	/**
	 * WHERE clause of the filters.
	 *
	 * @param array<string,mixed> $filters Filters.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private function where( array $filters ): array {
		$where  = array( 'id_shop = %d' );
		$params = array( $this->shop_id );
		foreach ( array( 'channel', 'status', 'object_type' ) as $column ) {
			if ( '' !== (string) ( $filters[ $column ] ?? '' ) ) {
				$where[]  = $column . ' = %s';
				$params[] = (string) $filters[ $column ];
			}
		}
		if ( ! empty( $filters['object_id'] ) ) {
			$where[]  = 'object_id = %d';
			$params[] = (int) $filters['object_id'];
		}
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $filters['from'] ?? '' ) ) ) {
			$where[]  = 'date_add >= %s';
			$params[] = $filters['from'] . ' 00:00:00';
		}
		if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $filters['to'] ?? '' ) ) ) {
			$where[]  = 'date_add <= %s';
			$params[] = $filters['to'] . ' 23:59:59';
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Payload JSON → array.
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private static function decode( array $row ): array {
		$payload        = null === $row['payload'] ? null : json_decode( (string) $row['payload'], true );
		$row['payload'] = is_array( $payload ) ? $payload : null;
		$row['id']      = (int) $row['id_notification_log'];

		return $row;
	}
}
