<?php
/**
 * One row of the bs_read_page table.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Model;

use InvalidArgumentException;

/**
 * Read-page settings and generated audio of a single post. All SQL for the
 * table lives here; services work with this object only.
 */
final class ReadPage {

	public const TABLE = 'bs_read_page';

	public const STATUS_IDLE       = 'idle';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_DONE       = 'done';
	public const STATUS_FAILED     = 'failed';

	private const STATUSES      = array( self::STATUS_IDLE, self::STATUS_PROCESSING, self::STATUS_DONE, self::STATUS_FAILED );
	private const CACHE_GROUP   = 'bs_read_page';
	private const CACHE_MISSING = 'none';
	private const ERROR_MAX_LEN = 500;

	/**
	 * Primary key, 0 until the row is saved.
	 *
	 * @var int
	 */
	private int $id = 0;

	/**
	 * Post the row belongs to.
	 *
	 * @var int
	 */
	private int $post_id;

	/**
	 * Whether the player is switched on for the post.
	 *
	 * @var bool
	 */
	private bool $state = false;

	/**
	 * Generation status, one of the STATUS_* constants.
	 *
	 * @var string
	 */
	private string $status = self::STATUS_IDLE;

	/**
	 * Audio file path relative to the uploads folder, '' when there is none.
	 *
	 * @var string
	 */
	private string $audio_file = '';

	/**
	 * Length of the audio in seconds, 0 when unknown.
	 *
	 * @var int
	 */
	private int $duration_seconds = 0;

	/**
	 * Why the last generation failed, '' when it did not.
	 *
	 * @var string
	 */
	private string $error_message = '';

	/**
	 * Last change, UTC, MySQL datetime.
	 *
	 * @var string
	 */
	private string $updated_at = '';

	/**
	 * Constructor.
	 *
	 * @param int $post_id Post the row belongs to.
	 * @throws InvalidArgumentException When the post id is not positive.
	 */
	public function __construct( int $post_id ) {
		$this->set_post_id( $post_id );
	}

	/**
	 * Primary key.
	 */
	public function get_id(): int {
		return $this->id;
	}

	/**
	 * Sets the primary key.
	 *
	 * @param int $id Row id.
	 */
	public function set_id( int $id ): void {
		$this->id = max( 0, $id );
	}

	/**
	 * Post id.
	 */
	public function get_post_id(): int {
		return $this->post_id;
	}

	/**
	 * Sets the post id.
	 *
	 * @param int $post_id Post id.
	 * @throws InvalidArgumentException When the post id is not positive.
	 */
	public function set_post_id( int $post_id ): void {
		if ( $post_id <= 0 ) {
			throw new InvalidArgumentException( 'post_id must be a positive integer.' );
		}
		$this->post_id = $post_id;
	}

	/**
	 * Whether the player is switched on.
	 */
	public function get_state(): bool {
		return $this->state;
	}

	/**
	 * Switches the player on or off.
	 *
	 * @param bool $state On or off.
	 */
	public function set_state( bool $state ): void {
		$this->state = $state;
	}

	/**
	 * Generation status.
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * Sets the generation status.
	 *
	 * @param string $status One of the STATUS_* constants.
	 * @throws InvalidArgumentException For an unknown status.
	 */
	public function set_status( string $status ): void {
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			throw new InvalidArgumentException( 'Unknown read-page status.' );
		}
		$this->status = $status;
	}

	/**
	 * Audio file path relative to the uploads folder.
	 */
	public function get_audio_file(): string {
		return $this->audio_file;
	}

	/**
	 * Sets the audio file path (relative to the uploads folder).
	 *
	 * @param string $audio_file Relative path, '' for none.
	 */
	public function set_audio_file( string $audio_file ): void {
		$this->audio_file = ltrim( $audio_file, '/' );
	}

	/**
	 * Audio length in seconds.
	 */
	public function get_duration_seconds(): int {
		return $this->duration_seconds;
	}

	/**
	 * Sets the audio length.
	 *
	 * @param int $duration_seconds Seconds; negative values become 0.
	 */
	public function set_duration_seconds( int $duration_seconds ): void {
		$this->duration_seconds = max( 0, $duration_seconds );
	}

	/**
	 * Why the last generation failed.
	 */
	public function get_error_message(): string {
		return $this->error_message;
	}

	/**
	 * Sets the failure reason (cut to the column length).
	 *
	 * @param string $error_message Reason, '' to clear.
	 */
	public function set_error_message( string $error_message ): void {
		$this->error_message = mb_substr( $error_message, 0, self::ERROR_MAX_LEN );
	}

	/**
	 * Last change (UTC, MySQL datetime).
	 */
	public function get_updated_at(): string {
		return $this->updated_at;
	}

	/**
	 * Sets the last-change time.
	 *
	 * @param string $updated_at UTC MySQL datetime.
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
		$model = new self( (int) ( $row['post_id'] ?? 0 ) );
		$model->set_id( (int) ( $row['id'] ?? 0 ) );
		$model->set_state( (bool) (int) ( $row['state'] ?? 0 ) );
		$model->set_status( (string) ( $row['status'] ?? self::STATUS_IDLE ) );
		$model->set_audio_file( (string) ( $row['audio_file'] ?? '' ) );
		$model->set_duration_seconds( (int) ( $row['duration_seconds'] ?? 0 ) );
		$model->set_error_message( (string) ( $row['error_message'] ?? '' ) );
		$model->set_updated_at( (string) ( $row['updated_at'] ?? '' ) );

		return $model;
	}

	/**
	 * Column values as written to the database (without the id).
	 *
	 * @return array<string,int|string>
	 */
	public function to_row(): array {
		return array(
			'post_id'          => $this->post_id,
			'state'            => (int) $this->state,
			'status'           => $this->status,
			'audio_file'       => $this->audio_file,
			'duration_seconds' => $this->duration_seconds,
			'error_message'    => $this->error_message,
			'updated_at'       => $this->updated_at,
		);
	}

	/**
	 * Loads the row of a post, or null when the post has none.
	 *
	 * @param int $post_id Post id.
	 */
	public static function find_by_post_id( int $post_id ): ?self {
		global $wpdb;

		$cached = wp_cache_get( $post_id, self::CACHE_GROUP );
		if ( self::CACHE_MISSING === $cached ) {
			return null;
		}
		if ( is_array( $cached ) ) {
			return self::from_row( $cached );
		}

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $wpdb->prefix . self::TABLE, $post_id ),
			ARRAY_A
		);
		// A post without a row is the common case on the public site, so cache that answer too.
		wp_cache_set( $post_id, is_array( $row ) ? $row : self::CACHE_MISSING, self::CACHE_GROUP );

		return is_array( $row ) ? self::from_row( $row ) : null;
	}

	/**
	 * Loads the row of a post, or a new unsaved one.
	 *
	 * @param int $post_id Post id.
	 */
	public static function for_post( int $post_id ): self {
		return self::find_by_post_id( $post_id ) ?? new self( $post_id );
	}

	/**
	 * Relative paths of every stored audio file (used on uninstall).
	 *
	 * @return string[]
	 */
	public static function all_audio_files(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching -- runs once, on uninstall.
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT audio_file FROM %i WHERE audio_file <> ''", $wpdb->prefix . self::TABLE ) );
	}

	/**
	 * Inserts or updates the row.
	 *
	 * @return bool False when the database rejected the write.
	 */
	public function save(): bool {
		global $wpdb;

		$this->updated_at = gmdate( 'Y-m-d H:i:s' );
		$table            = $wpdb->prefix . self::TABLE;
		$formats          = array( '%d', '%d', '%s', '%s', '%d', '%s', '%s' );

		if ( $this->id > 0 ) {
			$written = $wpdb->update( $table, $this->to_row(), array( 'id' => $this->id ), $formats, array( '%d' ) );
		} else {
			$written = $wpdb->insert( $table, $this->to_row(), $formats );
			if ( false !== $written ) {
				$this->id = (int) $wpdb->insert_id;
			}
		}
		wp_cache_delete( $this->post_id, self::CACHE_GROUP );

		return false !== $written;
	}

	/**
	 * Deletes the row.
	 *
	 * @return bool False when the database rejected the delete.
	 */
	public function delete(): bool {
		global $wpdb;

		$deleted = $wpdb->delete( $wpdb->prefix . self::TABLE, array( 'post_id' => $this->post_id ), array( '%d' ) );
		wp_cache_delete( $this->post_id, self::CACHE_GROUP );
		$this->id = 0;

		return false !== $deleted;
	}
}
