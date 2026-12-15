<?php
/**
 * Creates, seeds and drops the plugin tables from the files in data/.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Database;

use wpdb;

/**
 * Every data/<table>.sql file is one table; data/seeds/*.sql hold the rows a new shop starts with.
 */
final class Migrator {

	private const SEED_DIR = 'seeds';

	/**
	 * Constructor.
	 *
	 * @param wpdb   $db       WordPress database object.
	 * @param string $data_dir Absolute path of the data/ folder.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly string $data_dir
	) {}

	/**
	 * Creates or updates every table, then runs the seed files that have not run yet.
	 *
	 * @param string[] $applied_seeds Seed file names that already ran on this site.
	 * @return string[] Seed file names that have run after this call; the caller stores them.
	 */
	public function migrate( array $applied_seeds ): array {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( $this->table_files() as $file ) {
			dbDelta( $this->prepare_sql( (string) file_get_contents( $file ) ) );
		}

		return $this->seed( $applied_seeds );
	}

	/**
	 * Runs the pending seed files. A seed runs once, so a row the shop owner deleted does not come back.
	 *
	 * @param string[] $applied_seeds Seed file names that already ran.
	 * @return string[] Seed file names that have run after this call.
	 */
	public function seed( array $applied_seeds ): array {
		foreach ( $this->pending_seeds( $applied_seeds ) as $name ) {
			foreach ( $this->statements( (string) file_get_contents( $this->data_dir . '/' . self::SEED_DIR . '/' . $name ) ) as $statement ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- static SQL shipped with the plugin, no user input.
				if ( false === $this->db->query( $statement ) ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed seed must leave a trace.
					error_log( '[bs-store] Seed statement failed in ' . $name . ': ' . $this->db->last_error );
				}
			}
			$applied_seeds[] = $name;
		}

		return $applied_seeds;
	}

	/**
	 * Seed files that have not run yet, in name order.
	 *
	 * @param string[] $applied_seeds Seed file names that already ran.
	 * @return string[]
	 */
	public function pending_seeds( array $applied_seeds ): array {
		$files = glob( $this->data_dir . '/' . self::SEED_DIR . '/*.sql' );
		$names = array_map( 'basename', false === $files ? array() : $files );
		sort( $names );

		return array_values( array_diff( $names, $applied_seeds ) );
	}

	/**
	 * Drops every table the plugin created.
	 */
	public function drop(): void {
		foreach ( $this->table_names() as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name comes from our own file names.
			$this->db->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
	}

	/**
	 * Full table names, taken from the file names in data/.
	 *
	 * @return string[]
	 */
	public function table_names(): array {
		return array_map(
			fn( string $file ): string => $this->db->prefix . basename( $file, '.sql' ),
			$this->table_files()
		);
	}

	/**
	 * Removes "--" comment lines and fills in the table prefix and the charset clause.
	 *
	 * @param string $sql SQL with {prefix} and {charset_collate} placeholders.
	 */
	public function prepare_sql( string $sql ): string {
		// Comments go first: dbDelta splits on ";" and would cut a statement at one written inside a comment.
		return strtr(
			(string) preg_replace( '/^\s*--.*$/m', '', $sql ),
			array(
				'{prefix}'          => $this->db->prefix,
				'{charset_collate}' => $this->db->get_charset_collate(),
			)
		);
	}

	/**
	 * Splits a SQL file into statements, without comments and blanks.
	 *
	 * @param string $sql File contents.
	 * @return string[]
	 */
	public function statements( string $sql ): array {
		return array_values( array_filter( array_map( 'trim', explode( ';', $this->prepare_sql( $sql ) ) ) ) );
	}

	/**
	 * Table definition files.
	 *
	 * @return string[]
	 */
	private function table_files(): array {
		$files = glob( $this->data_dir . '/*.sql' );

		return false === $files ? array() : $files;
	}
}
