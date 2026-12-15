<?php
/**
 * Value object describing the Blazing Sun custom-table prefix.
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner;

use wpdb;

final class TablePrefix {

	public function __construct(
		private readonly wpdb $wpdb,
	) {}

	/**
	 * Resolve the BS-table prefix (e.g. "wp_bs_" for the standard prefix).
	 */
	public function value(): string {
		$base = rtrim( (string) $this->wpdb->prefix, '_' );
		return $base . '_bs_';
	}

	/**
	 * Whether a fully-qualified table exists in the current DB.
	 */
	public function table_exists( string $table_name ): bool {
		$like = $this->wpdb->esc_like( $table_name );
		$sql  = $this->wpdb->prepare( 'SHOW TABLES LIKE %s', $like );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $sql is the result of $wpdb->prepare(); admin-only schema introspection.
		$row = $this->wpdb->get_var( $sql );
		return is_string( $row ) && '' !== $row;
	}

	/**
	 * Discover every table whose name starts with the BS prefix.
	 *
	 * @return list<string>
	 */
	public function discover(): array {
		$like = $this->wpdb->esc_like( $this->value() ) . '%';
		$sql  = $this->wpdb->prepare( 'SHOW TABLES LIKE %s', $like );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above.
		$rows = $this->wpdb->get_col( $sql );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		return array_values( array_map( 'strval', $rows ) );
	}
}
