<?php
/**
 * RecordTable — plain create / read / update / delete for the admin-edited
 * GDPR tables (processing register, breach log).
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

abstract class RecordTable {

	public const MAX_ROWS = 500;

	/** Key of the table in GdprSchema. */
	abstract protected function key(): string;

	/**
	 * Inserts ($id = 0) or updates a row.
	 *
	 * @param array<string,mixed> $data Cleaned columns.
	 * @return int The row id, 0 on failure.
	 */
	public function save( int $id, array $data ): int {
		global $wpdb;
		$table              = GdprSchema::table( $this->key() );
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( $id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom theme table.
			$ok = false !== $wpdb->update( $table, $data, array( 'id' => $id ) );
		} else {
			$data['created_at'] = $data['updated_at'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
			$ok = false !== $wpdb->insert( $table, $data );
			$id = $ok ? (int) $wpdb->insert_id : 0;
		}
		if ( ! $ok ) {
			GdprSchema::log_write_failure( $id > 0 ? 'update' : 'insert', $table, $id );
			return 0;
		}

		return $id;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$table = GdprSchema::table( $this->key() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function all(): array {
		global $wpdb;
		$table = GdprSchema::table( $this->key() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", self::MAX_ROWS ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	public function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom theme table.
		return false !== $wpdb->delete( GdprSchema::table( $this->key() ), array( 'id' => $id ), array( '%d' ) );
	}

	/** A text field of a submitted form. */
	protected static function text( array $raw, string $field, bool $multiline = true ): string {
		$value = (string) ( $raw[ $field ] ?? '' );

		return substr( $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ), 0, 5000 );
	}

	/** A `datetime-local` field (site time) as UTC MySQL datetime, or null when empty or invalid. */
	protected static function datetime( array $raw, string $field ): ?string {
		$value = (string) ( $raw[ $field ] ?? '' );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			return null;
		}
		$time = strtotime( str_replace( 'T', ' ', $value ) . ' ' . self::offset() );

		return false === $time ? null : gmdate( 'Y-m-d H:i:s', $time );
	}

	/** The site's UTC offset as +hh:mm. */
	private static function offset(): string {
		$hours = (float) get_option( 'gmt_offset', 0 );

		return sprintf( '%s%02d:%02d', $hours < 0 ? '-' : '+', (int) abs( $hours ), (int) round( fmod( abs( $hours ), 1 ) * 60 ) );
	}
}
