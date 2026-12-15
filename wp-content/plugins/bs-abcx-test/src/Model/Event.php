<?php
/**
 * One row of the bs_abcx_events table: a landing or a conversion.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Model;

/**
 * One row of the bs_abcx_events table: a landing or a conversion. All SQL for the table lives here; the service works with this object only.
 */
final class Event {

	public const TABLE = 'bs_abcx_events';

	public const TYPE_LANDING    = 'landing';
	public const TYPE_CONVERSION = 'conversion';

	/**
	 * Primary key, 0 until the row is saved.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * Test the event belongs to.
	 *
	 * @var int
	 */
	private int $test_id = 0;

	/**
	 * Page the event happened on.
	 *
	 * @var int
	 */
	private int $variant_id = 0;

	/**
	 * Anonymous visitor id (32 hex characters).
	 *
	 * @var string
	 */
	private string $visitor_id = '';

	/**
	 * Either TYPE_LANDING or TYPE_CONVERSION.
	 *
	 * @var string
	 */
	private string $event_type = self::TYPE_LANDING;

	/**
	 * When it happened (UTC, MySQL datetime).
	 *
	 * @var string
	 */
	private string $created_at = '';

	/**
	 * Primary key, 0 until the row is saved.
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Sets: primary key, 0 until the row is saved.
	 *
	 * @param int $id New value.
	 */
	public function set_id( int $id ): void {
		$this->id = max( 0, $id );
	}

	/**
	 * Test the event belongs to.
	 */
	public function get_test_id(): int {
		return $this->test_id;
	}

	/**
	 * Sets: test the event belongs to.
	 *
	 * @param int $test_id New value.
	 */
	public function set_test_id( int $test_id ): void {
		$this->test_id = max( 0, $test_id );
	}

	/**
	 * Page the event happened on.
	 */
	public function get_variant_id(): int {
		return $this->variant_id;
	}

	/**
	 * Sets: page the event happened on.
	 *
	 * @param int $variant_id New value.
	 */
	public function set_variant_id( int $variant_id ): void {
		$this->variant_id = max( 0, $variant_id );
	}

	/**
	 * Anonymous visitor id (32 hex characters).
	 */
	public function get_visitor_id(): string {
		return $this->visitor_id;
	}

	/**
	 * Sets: anonymous visitor id (32 hex characters).
	 *
	 * @param string $visitor_id New value.
	 */
	public function set_visitor_id( string $visitor_id ): void {
		$this->visitor_id = $visitor_id;
	}

	/**
	 * Either TYPE_LANDING or TYPE_CONVERSION.
	 */
	public function get_event_type(): string {
		return $this->event_type;
	}

	/**
	 * Sets: either TYPE_LANDING or TYPE_CONVERSION.
	 *
	 * @param string $event_type New value.
	 */
	public function set_event_type( string $event_type ): void {
		$this->event_type = self::TYPE_CONVERSION === $event_type ? self::TYPE_CONVERSION : self::TYPE_LANDING;
	}

	/**
	 * When it happened (UTC, MySQL datetime).
	 */
	public function get_created_at(): string {
		return $this->created_at;
	}

	/**
	 * Sets: when it happened (UTC, MySQL datetime).
	 *
	 * @param string $created_at New value.
	 */
	public function set_created_at( string $created_at ): void {
		$this->created_at = $created_at;
	}

	/**
	 * Builds the object from a database row.
	 *
	 * @param array<string,mixed> $row Row as an associative array.
	 */
	public static function from_row( array $row ): self {
		$model = new self();
		$model->set_id( (int) ( $row['id'] ?? 0 ) );
		$model->set_test_id( (int) ( $row['test_id'] ?? 0 ) );
		$model->set_variant_id( (int) ( $row['variant_id'] ?? 0 ) );
		$model->set_visitor_id( (string) ( $row['visitor_id'] ?? '' ) );
		$model->set_event_type( (string) ( $row['event_type'] ?? self::TYPE_LANDING ) );
		$model->set_created_at( (string) ( $row['created_at'] ?? '' ) );

		return $model;
	}

	/**
	 * Inserts the event.
	 *
	 * @return bool False when the database rejected the write.
	 */
	public function save(): bool {
		global $wpdb;

		$this->created_at = gmdate( 'Y-m-d H:i:s' );
		$inserted         = $wpdb->insert(
			$wpdb->prefix . self::TABLE,
			array(
				'test_id'    => $this->test_id,
				'variant_id' => $this->variant_id,
				'visitor_id' => $this->visitor_id,
				'event_type' => $this->event_type,
				'created_at' => $this->created_at,
			),
			array( '%d', '%d', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return false;
		}
		$this->id = (int) $wpdb->insert_id;

		return true;
	}

	/**
	 * Total and unique-visitor counts of a test, one row per page and event type.
	 *
	 * @param int $test_id Test id.
	 * @return array<int,array{variant_id:int,event_type:string,total:int,unique_visitors:int}>
	 */
	public static function counts_by_test( int $test_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- the report must show current numbers.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT variant_id, event_type, COUNT(*) AS total, COUNT(DISTINCT visitor_id) AS unique_visitors FROM %i WHERE test_id = %d GROUP BY variant_id, event_type',
				$wpdb->prefix . self::TABLE,
				$test_id
			),
			ARRAY_A
		);

		return array_map(
			static fn( array $row ): array => array(
				'variant_id'      => (int) $row['variant_id'],
				'event_type'      => (string) $row['event_type'],
				'total'           => (int) $row['total'],
				'unique_visitors' => (int) $row['unique_visitors'],
			),
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Deletes every event of a page (when the page leaves its test).
	 *
	 * @param int $variant_id Variant id.
	 * @return bool False when the database rejected the delete.
	 */
	public static function delete_by_variant( int $variant_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- write.
		return false !== $wpdb->delete( $wpdb->prefix . self::TABLE, array( 'variant_id' => $variant_id ), '%d' );
	}
}
