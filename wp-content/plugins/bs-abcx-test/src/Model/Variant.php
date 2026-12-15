<?php
/**
 * One row of the bs_abcx_variants table: a page of a test.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

namespace BlazingSun\AbcxTest\Model;

/**
 * One row of the bs_abcx_variants table: a page of a test. All SQL for the table lives here; the service works with this object only.
 */
final class Variant {

	public const TABLE = 'bs_abcx_variants';

	/**
	 * Primary key, 0 until the row is saved.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * Test the page belongs to.
	 *
	 * @var int
	 */
	private int $test_id = 0;

	/**
	 * The page visitors are sent to.
	 *
	 * @var int
	 */
	private int $post_id = 0;

	/**
	 * Letter shown in reports (A, B, C ...).
	 *
	 * @var string
	 */
	private string $label = '';

	/**
	 * The "#id" or ".class" of the element whose click is a conversion.
	 *
	 * @var string
	 */
	private string $conversion_selector = '';

	/**
	 * Position inside the test, starting at 0.
	 *
	 * @var int
	 */
	private int $sort_order = 0;

	/**
	 * How many visitors were sent to this page.
	 *
	 * @var int
	 */
	private int $assigned_count = 0;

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
	 * Test the page belongs to.
	 */
	public function get_test_id(): int {
		return $this->test_id;
	}

	/**
	 * Sets: test the page belongs to.
	 *
	 * @param int $test_id New value.
	 */
	public function set_test_id( int $test_id ): void {
		$this->test_id = max( 0, $test_id );
	}

	/**
	 * The page visitors are sent to.
	 */
	public function get_post_id(): int {
		return $this->post_id;
	}

	/**
	 * Sets: the page visitors are sent to.
	 *
	 * @param int $post_id New value.
	 */
	public function set_post_id( int $post_id ): void {
		$this->post_id = max( 0, $post_id );
	}

	/**
	 * Letter shown in reports (A, B, C ...).
	 */
	public function get_label(): string {
		return $this->label;
	}

	/**
	 * Sets: letter shown in reports (A, B, C ...).
	 *
	 * @param string $label New value.
	 */
	public function set_label( string $label ): void {
		$this->label = mb_substr( $label, 0, 10 );
	}

	/**
	 * The "#id" or ".class" of the element whose click is a conversion.
	 */
	public function get_conversion_selector(): string {
		return $this->conversion_selector;
	}

	/**
	 * Sets: the "#id" or ".class" of the element whose click is a conversion.
	 *
	 * @param string $conversion_selector New value.
	 */
	public function set_conversion_selector( string $conversion_selector ): void {
		$this->conversion_selector = mb_substr( $conversion_selector, 0, 190 );
	}

	/**
	 * Position inside the test, starting at 0.
	 */
	public function get_sort_order(): int {
		return $this->sort_order;
	}

	/**
	 * Sets: position inside the test, starting at 0.
	 *
	 * @param int $sort_order New value.
	 */
	public function set_sort_order( int $sort_order ): void {
		$this->sort_order = max( 0, $sort_order );
	}

	/**
	 * How many visitors were sent to this page.
	 */
	public function get_assigned_count(): int {
		return $this->assigned_count;
	}

	/**
	 * Sets: how many visitors were sent to this page.
	 *
	 * @param int $assigned_count New value.
	 */
	public function set_assigned_count( int $assigned_count ): void {
		$this->assigned_count = max( 0, $assigned_count );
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
		$model->set_post_id( (int) ( $row['post_id'] ?? 0 ) );
		$model->set_label( (string) ( $row['label'] ?? '' ) );
		$model->set_conversion_selector( (string) ( $row['conversion_selector'] ?? '' ) );
		$model->set_sort_order( (int) ( $row['sort_order'] ?? 0 ) );
		$model->set_assigned_count( (int) ( $row['assigned_count'] ?? 0 ) );

		return $model;
	}

	/**
	 * The pages of a test, in order.
	 *
	 * @param int $test_id Test id.
	 * @return self[]
	 */
	public static function find_by_test( int $test_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- assigned_count must be fresh to keep the split even.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE test_id = %d ORDER BY sort_order, id', $wpdb->prefix . self::TABLE, $test_id ), ARRAY_A );

		return array_map( array( self::class, 'from_row' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * The variant a page is, if it is in a test.
	 *
	 * @param int $post_id Page id.
	 */
	public static function find_by_post( int $post_id ): ?self {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by TestService.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $wpdb->prefix . self::TABLE, $post_id ), ARRAY_A );

		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Finds a variant by id.
	 *
	 * @param int $id Variant id.
	 */
	public static function find( int $id ): ?self {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- cached by TestService.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $wpdb->prefix . self::TABLE, $id ), ARRAY_A );

		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Inserts or updates the row. assigned_count is never written here; see count_assignment().
	 *
	 * @return bool False when the database rejected the write.
	 */
	public function save(): bool {
		global $wpdb;

		$table   = $wpdb->prefix . self::TABLE;
		$data    = array(
			'test_id'             => $this->test_id,
			'post_id'             => $this->post_id,
			'label'               => $this->label,
			'conversion_selector' => $this->conversion_selector,
			'sort_order'          => $this->sort_order,
		);
		$formats = array( '%d', '%d', '%s', '%s', '%d' );

		if ( $this->id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- write.
			return false !== $wpdb->update( $table, $data, array( 'id' => $this->id ), $formats, '%d' );
		}
		if ( false === $wpdb->insert( $table, $data, $formats ) ) {
			return false;
		}
		$this->id = (int) $wpdb->insert_id;

		return true;
	}

	/**
	 * Adds one to assigned_count in the database (one statement, so two visitors arriving together are both counted).
	 *
	 * @return bool False when the database rejected the write.
	 */
	public function count_assignment(): bool {
		global $wpdb;

		++$this->assigned_count;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- write.
		return false !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET assigned_count = assigned_count + 1 WHERE id = %d', $wpdb->prefix . self::TABLE, $this->id ) );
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
