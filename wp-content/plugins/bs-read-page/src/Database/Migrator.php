<?php
/**
 * Creates, seeds and drops the plugin tables from the files in data/.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Database;

use wpdb;

/**
 * Every data/<table>.sql file is one table; data/seed.sql holds the seed rows.
 */
final class Migrator {

	private const SEED_FILE = 'seed.sql';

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
	 * Creates or updates every table, then runs the seed statements.
	 */
	public function migrate(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( $this->table_files() as $file ) {
			dbDelta( $this->prepare_sql( (string) file_get_contents( $file ) ) );
		}

		$seed_file = $this->data_dir . '/' . self::SEED_FILE;
		$seed      = is_readable( $seed_file ) ? (string) file_get_contents( $seed_file ) : '';
		foreach ( $this->statements( $seed ) as $statement ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- static SQL shipped with the plugin, no user input.
			if ( false === $this->db->query( $statement ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed seed must leave a trace.
				error_log( '[bs-read-page] Seed statement failed: ' . $this->db->last_error );
			}
		}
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
	 * Table definition files (everything in data/ except the seed file).
	 *
	 * @return string[]
	 */
	private function table_files(): array {
		$files = glob( $this->data_dir . '/*.sql' );

		return array_values(
			array_filter(
				false === $files ? array() : $files,
				static fn( string $file ): bool => self::SEED_FILE !== basename( $file )
			)
		);
	}
}
