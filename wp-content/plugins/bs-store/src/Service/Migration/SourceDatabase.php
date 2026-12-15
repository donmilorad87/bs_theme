<?php
/**
 * Read-only connection to the database of the shop being imported.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Migration;

use wpdb;

/**
 * A second wpdb (for prepare() with %i placeholders) that never stops the page on a failed connection, marks its
 * session read-only, and runs nothing but SELECT and SHOW.
 */
final class SourceDatabase extends wpdb {

	/** Table prefix of the source shop (tb_, ps_). */
	public string $source_prefix = '';

	/**
	 * Connects; check connected() afterwards.
	 *
	 * @param array{host:string,port:int,name:string,user:string,pass:string,prefix:string} $conn Connection.
	 */
	public function __construct( array $conn ) { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found -- does not call the parent: it would stop the page when the connection fails.
		$this->hide_errors();
		$this->dbuser        = $conn['user'];
		$this->dbpassword    = $conn['pass'];
		$this->dbname        = $conn['name'];
		$this->dbhost        = $conn['host'] . ':' . $conn['port'];
		$this->source_prefix = $conn['prefix'];
		$this->charset       = 'utf8mb4';
		if ( $this->db_connect( false ) ) {
			parent::query( 'SET SESSION TRANSACTION READ ONLY' );
		}
	}

	/**
	 * True when the connection is open and the database was selected.
	 */
	public function connected(): bool {
		return $this->ready && null === $this->error;
	}

	/**
	 * Runs a read query; anything else is refused.
	 *
	 * @param string $sql Prepared SELECT or SHOW query.
	 * @return array<int,array<string,mixed>>
	 */
	public function rows( string $sql ): array {
		if ( 1 !== preg_match( '/^\s*(SELECT|SHOW)\s/i', $sql ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- every caller passes a prepared query.
		$rows = $this->get_results( $sql, ARRAY_A );
		if ( '' !== $this->last_error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed read must leave a trace.
			error_log( '[bs-store] Shop import: reading the source failed: ' . $this->last_error );
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Full name of a source table.
	 *
	 * @param string $table Table name without prefix.
	 */
	public function table( string $table ): string {
		return $this->source_prefix . $table;
	}
}
