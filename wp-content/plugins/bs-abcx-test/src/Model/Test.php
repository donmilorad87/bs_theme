<?php
/**
 * One row of the bs_abcx_tests table: a test.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Model;

/**
 * One row of the bs_abcx_tests table: a test. All SQL for the table lives here; the service works with this object only.
 */
final class Test {

	public const TABLE = 'bs_abcx_tests';

	public const STATUS_RUNNING = 'running';
	public const STATUS_STOPPED = 'stopped';

	/**
	 * Primary key, 0 until the row is saved.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * Name shown in wp-admin.
	 *
	 * @var string
	 */
	private string $name = '';

	/**
	 * Last part of the entry address /abcx/<slug>/.
	 *
	 * @var string
	 */
	private string $slug = '';

	/**
	 * Either STATUS_RUNNING or STATUS_STOPPED.
	 *
	 * @var string
	 */
	private string $status = self::STATUS_STOPPED;

	/**
	 * Creation time (UTC, MySQL datetime).
	 *
	 * @var string
	 */
	private string $created_at = '';

	/**
	 * Last change (UTC, MySQL datetime).
	 *
	 * @var string
	 */
	private string $updated_at = '';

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
	 * Name shown in wp-admin.
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Sets: name shown in wp-admin.
	 *
	 * @param string $name New value.
	 */
	public function set_name( string $name ): void {
		$this->name = mb_substr( $name, 0, 190 );
	}

	/**
	 * Last part of the entry address /abcx/<slug>/.
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Sets: last part of the entry address /abcx/<slug>/.
	 *
	 * @param string $slug New value.
	 */
	public function set_slug( string $slug ): void {
		$this->slug = mb_substr( $slug, 0, 100 );
	}

	/**
	 * Either STATUS_RUNNING or STATUS_STOPPED.
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * Sets: either STATUS_RUNNING or STATUS_STOPPED.
	 *
	 * @param string $status New value.
	 */
	public function set_status( string $status ): void {
		$this->status = self::STATUS_RUNNING === $status ? self::STATUS_RUNNING : self::STATUS_STOPPED;
	}

	/**
	 * Creation time (UTC, MySQL datetime).
	 */
	public function get_created_at(): string {
		return $this->created_at;
	}

	/**
	 * Sets: creation time (UTC, MySQL datetime).
	 *
	 * @param string $created_at New value.
	 */
	public function set_created_at( string $created_at ): void {
		$this->created_at = $created_at;
	}

	/**
	 * Last change (UTC, MySQL datetime).
	 */
	public function get_updated_at(): string {
		return $this->updated_at;
	}

	/**
	 * Sets: last change (UTC, MySQL datetime).
	 *
	 * @param string $updated_at New value.
	 */
	public function set_updated_at( string $updated_at ): void {
		$this->updated_at = $updated_at;
	}

	/**
	 * Builds the object from a database row.
	 *
	 * @param array<string,mixed> $row Row as an associative array.
	 */
	public static function from_row( array $row ): self {
		$model = new self();
		$model->set_id( (int) ( $row['id'] ?? 0 ) );
		$model->set_name( (string) ( $row['name'] ?? '' ) );
		$model->set_slug( (string) ( $row['slug'] ?? '' ) );
		$model->set_status( (string) ( $row['status'] ?? self::STATUS_STOPPED ) );
		$model->set_created_at( (string) ( $row['created_at'] ?? '' ) );
		$model->set_updated_at( (string) ( $row['updated_at'] ?? '' ) );

		return $model;
	}

	/**
	 * Whether visitors are being split and counted.
	 */
	public function is_running(): bool {
		return self::STATUS_RUNNING === $this->status;
	}

	/**
	 * Finds a test by id.
	 *
	 * @param int $id Test id.
	 */
	public static function find( int $id ): ?self {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by TestService.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . self::TABLE, $id ), ARRAY_A );

		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Finds a test by its slug.
	 *
	 * @param string $slug Slug.
	 */
	public static function find_by_slug( string $slug ): ?self {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by TestService.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', $wpdb->prefix . self::TABLE, $slug ), ARRAY_A );

		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Every test, newest first.
	 *
	 * @return self[]
	 */
	public static function find_all(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- admin list, always fresh.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 500', $wpdb->prefix . self::TABLE ), ARRAY_A );

		return array_map( array( self::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Inserts or updates the row.
	 *
	 * @return bool False when the database rejected the write.
	 */
	public function save(): bool {
		global $wpdb;

		$now              = gmdate( 'Y-m-d H:i:s' );
		$this->updated_at = $now;
		$table            = $wpdb->prefix . self::TABLE;
		$data             = array(
			'name'       => $this->name,
			'slug'       => $this->slug,
			'status'     => $this->status,
			'updated_at' => $now,
		);

		if ( $this->id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- write.
			return false !== $wpdb->update( $table, $data, array( 'id' => $this->id ), '%s', '%d' );
		}

		$this->created_at = $now;
		if ( false === $wpdb->insert( $table, $data + array( 'created_at' => $now ), '%s' ) ) {
			return false;
		}
		$this->id = (int) $wpdb->insert_id;

		return true;
	}

	/**
	 * Deletes the row.
	 *
	 * @return bool False when the database rejected the delete.
	 */
	public function delete(): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- write.
		return false !== $wpdb->delete( $wpdb->prefix . self::TABLE, array( 'id' => $this->id ), '%d' );
	}
}
