<?php
/**
 * Rows of bs_store_recovery_cart and bs_store_recovery_event. Times are stored in UTC.
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

namespace BlazingSun\StoreRecovery\Service;

use wpdb;

/**
 * All SQL of the plugin (prepared, %i for identifiers).
 */
final class Repository {

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Unix time → UTC datetime column value.
	 *
	 * @param int $time Unix time.
	 */
	public static function dt( int $time ): string {
		return gmdate( 'Y-m-d H:i:s', $time );
	}

	/**
	 * UTC datetime column value → Unix time (0 for empty / zero dates).
	 *
	 * @param mixed $value Column value.
	 */
	public static function ts( $value ): int {
		$value = (string) $value;

		return '' === $value || str_starts_with( $value, '0000' ) ? 0 : (int) strtotime( $value . ' UTC' );
	}

	/**
	 * Carts table.
	 */
	public function carts(): string {
		return $this->db->prefix . 'bs_store_recovery_cart';
	}

	/**
	 * Events table.
	 */
	public function events_table(): string {
		return $this->db->prefix . 'bs_store_recovery_event';
	}

	/**
	 * One followed cart.
	 *
	 * @param int $id Id.
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; fresh row.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_recovery_cart = %d', $this->carts(), $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Followed row of a store cart.
	 *
	 * @param int $id_cart Store cart.
	 * @return array<string,mixed>|null
	 */
	public function by_cart( int $id_cart ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; fresh row.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_cart = %d', $this->carts(), $id_cart ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Rows an order of this cart closes: the cart's own row and carts merged into it by a recovery link.
	 *
	 * @param int $id_cart Store cart of the order.
	 * @return array<int,array<string,mixed>>
	 */
	public function for_order( int $id_cart ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; fresh rows.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_cart = %d OR id_cart_merged = %d LIMIT 10', $this->carts(), $id_cart, $id_cart ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Inserts or updates the row of a store cart.
	 *
	 * @param int                 $id_cart Store cart.
	 * @param array<string,mixed> $data    Columns.
	 * @return int Row id, 0 on failure.
	 */
	public function save_cart( int $id_cart, array $data ): int {
		$existing         = $this->by_cart( $id_cart );
		$data['date_upd'] = self::dt( time() );
		if ( null !== $existing ) {
			return $this->update( (int) $existing['id_recovery_cart'], $data ) ? (int) $existing['id_recovery_cart'] : 0;
		}
		$data += array(
			'id_cart'  => $id_cart,
			'date_add' => $data['date_upd'],
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( false === $this->db->insert( $this->carts(), $data ) ) {
			self::log( 'Saving the followed cart ' . $id_cart . ' failed: ' . $this->db->last_error );
			return 0;
		}

		return (int) $this->db->insert_id;
	}

	/**
	 * Updates a row.
	 *
	 * @param int                 $id   Row id.
	 * @param array<string,mixed> $data Columns.
	 */
	public function update( int $id, array $data ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->update( $this->carts(), $data, array( 'id_recovery_cart' => $id ) );
		if ( false === $done ) {
			self::log( 'Updating the followed cart #' . $id . ' failed: ' . $this->db->last_error );
		}

		return false !== $done;
	}

	/**
	 * Forgets a row and its events.
	 *
	 * @param int $id Row id.
	 */
	public function forget( int $id ): void {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables.
		$this->db->delete( $this->events_table(), array( 'id_recovery_cart' => $id ) );
		$this->db->delete( $this->carts(), array( 'id_recovery_cart' => $id ) );
		// phpcs:enable
	}

	/**
	 * Adds a timeline event.
	 *
	 * @param int                 $id   Row id.
	 * @param string              $type Event type.
	 * @param array<string,mixed> $more position, channel, detail, id_cart_rule.
	 * @return int Event id.
	 */
	public function event( int $id, string $type, array $more = array() ): int {
		$row = array_intersect_key( $more, array_flip( array( 'position', 'channel', 'detail', 'id_cart_rule' ) ) ) + array(
			'id_recovery_cart' => $id,
			'type'             => $type,
			'date_add'         => self::dt( time() ),
		);
		if ( isset( $row['detail'] ) ) {
			$row['detail'] = mb_substr( (string) $row['detail'], 0, 255 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return false === $this->db->insert( $this->events_table(), $row ) ? 0 : (int) $this->db->insert_id;
	}

	/**
	 * Updates an event.
	 *
	 * @param int                 $id_event Event.
	 * @param array<string,mixed> $data     Columns.
	 */
	public function update_event( int $id_event, array $data ): void {
		if ( isset( $data['detail'] ) ) {
			$data['detail'] = mb_substr( (string) $data['detail'], 0, 255 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$this->db->update( $this->events_table(), $data, array( 'id_recovery_event' => $id_event ) );
	}

	/**
	 * One event.
	 *
	 * @param int $id_event Event.
	 * @return array<string,mixed>|null
	 */
	public function find_event( int $id_event ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id_recovery_event = %d', $this->events_table(), $id_event ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Timeline of a row, oldest first.
	 *
	 * @param int $id Row id.
	 * @return array<int,array<string,mixed>>
	 */
	public function events( int $id ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE id_recovery_cart = %d ORDER BY id_recovery_event ASC LIMIT 200', $this->events_table(), $id ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rows still open whose last activity is older than a moment (candidates for abandoned or lost).
	 *
	 * @param int $before Unix time.
	 * @param int $limit  Batch.
	 * @return array<int,array<string,mixed>>
	 */
	public function idle( int $before, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; cron batch.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE status IN (%s, %s) AND date_activity < %s ORDER BY date_activity ASC LIMIT %d', $this->carts(), Abandonment::ACTIVE, Abandonment::ABANDONED, self::dt( $before ), $limit ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Abandoned rows whose next reminder may be due.
	 *
	 * @param int $now   Unix time.
	 * @param int $limit Batch.
	 * @return array<int,array<string,mixed>>
	 */
	public function due( int $now, int $limit ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; cron batch.
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE status = %s AND sequence_done = 0 AND (next_at IS NULL OR next_at <= %s) ORDER BY date_activity ASC LIMIT %d', $this->carts(), Abandonment::ABANDONED, self::dt( $now ), $limit ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * When a contact last got a reminder about any cart (frequency cap), null for never.
	 *
	 * @param array<string,mixed> $row Row.
	 */
	public function last_reminder( array $row ): ?int {
		$where  = array();
		$params = array( $this->carts() );
		foreach ( array( 'email', 'phone' ) as $column ) {
			if ( '' !== (string) $row[ $column ] ) {
				$where[]  = '%i = %s';
				$params[] = $column;
				$params[] = (string) $row[ $column ];
			}
		}
		if ( (int) $row['id_customer'] > 0 ) {
			$where[]  = 'id_customer = %d';
			$params[] = (int) $row['id_customer'];
		}
		if ( array() === $where ) {
			$own = self::ts( $row['last_reminder'] );

			return $own > 0 ? $own : null;
		}
		$sql = 'SELECT MAX(last_reminder) FROM %i WHERE ' . implode( ' OR ', $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- custom table; $sql holds only placeholders and fixed text.
		$last = self::ts( $this->db->get_var( $this->db->prepare( $sql, ...$params ) ) );

		return $last > 0 ? $last : null;
	}

	/**
	 * One page of the list.
	 *
	 * @param array{status?:string,kind?:string,contact?:string,from?:string,to?:string} $filters Filters (dates Y-m-d).
	 * @param int                                                                        $paged   Page.
	 * @param int                                                                        $per     Rows per page.
	 * @return array{rows:array<int,array<string,mixed>>,total:int}
	 */
	public function page( array $filters, int $paged, int $per ): array {
		$where  = array( '1 = 1' );
		$params = array();
		foreach ( array( 'status', 'kind' ) as $column ) {
			if ( '' !== (string) ( $filters[ $column ] ?? '' ) ) {
				$where[]  = $column . ' = %s';
				$params[] = (string) $filters[ $column ];
			}
		}
		if ( '' !== (string) ( $filters['contact'] ?? '' ) ) {
			$where[]  = '(email LIKE %s OR phone LIKE %s)';
			$like     = '%' . $this->db->esc_like( (string) $filters['contact'] ) . '%';
			$params[] = $like;
			$params[] = $like;
		}
		foreach ( array(
			'from' => '>=',
			'to'   => '<=',
		) as $key => $op ) {
			if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $filters[ $key ] ?? '' ) ) ) {
				$where[]  = 'date_activity ' . $op . ' %s';
				$params[] = $filters[ $key ] . ( '>=' === $op ? ' 00:00:00' : ' 23:59:59' );
			}
		}
		$sql = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $sql holds only placeholders and fixed text.
		$total = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", $this->carts(), ...$params ) );
		$rows  = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i WHERE {$sql} ORDER BY date_activity DESC, id_recovery_cart DESC LIMIT %d OFFSET %d", $this->carts(), ...array_merge( $params, array( $per, ( max( 1, $paged ) - 1 ) * $per ) ) ), ARRAY_A );
		// phpcs:enable

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Figures since a moment: abandoned (count, value), recovered (count, revenue), reminders sent, revenue by channel.
	 *
	 * @param int $since Unix time.
	 * @return array{abandoned:int,abandoned_value:float,recovered:int,revenue:float,reminders:int,channels:array<string,float>}
	 */
	public function stats( int $since ): array {
		$from = self::dt( $since );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; figures for one page view.
		$lost = $this->db->get_row( $this->db->prepare( 'SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS v FROM %i WHERE date_abandoned >= %s', $this->carts(), $from ), ARRAY_A );
		$won  = $this->db->get_row( $this->db->prepare( 'SELECT COUNT(*) AS n, COALESCE(SUM(revenue), 0) AS v FROM %i WHERE status = %s AND date_closed >= %s', $this->carts(), Abandonment::RECOVERED, $from ), ARRAY_A );
		$sent = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE type = %s AND date_add >= %s', $this->events_table(), 'reminder', $from ) );
		$by   = $this->db->get_results( $this->db->prepare( 'SELECT recovered_channel AS c, COALESCE(SUM(revenue), 0) AS v FROM %i WHERE status = %s AND date_closed >= %s GROUP BY recovered_channel', $this->carts(), Abandonment::RECOVERED, $from ), ARRAY_A );
		// phpcs:enable
		$channels = array();
		foreach ( is_array( $by ) ? $by : array() as $row ) {
			$channels[ (string) $row['c'] ] = (float) $row['v'];
		}

		return array(
			'abandoned'       => (int) ( $lost['n'] ?? 0 ),
			'abandoned_value' => (float) ( $lost['v'] ?? 0 ),
			'recovered'       => (int) ( $won['n'] ?? 0 ),
			'revenue'         => (float) ( $won['v'] ?? 0 ),
			'reminders'       => $sent,
			'channels'        => $channels,
		);
	}

	/**
	 * Logs a failure.
	 *
	 * @param string $message Message.
	 */
	public static function log( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- failures must leave a trace.
		error_log( '[bs-store-recovery] ' . $message );
	}
}
