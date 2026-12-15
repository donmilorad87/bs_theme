<?php
/**
 * Drops every Blazing Sun custom table discovered via the prefix.
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner\Cleaner;

use BlazingSun\Cleaner\TablePrefix;
use wpdb;

final class TableCleaner {

	public function __construct(
		private readonly wpdb $wpdb,
		private readonly TablePrefix $prefix,
	) {}

	public function run(): int {
		$count = 0;
		foreach ( $this->prefix->discover() as $table ) {
			$safe = preg_replace( '/[^a-zA-Z0-9_]/', '', $table );
			if ( null === $safe || '' === $safe ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only DROP; identifier is alnum-stripped.
			$this->wpdb->query( "DROP TABLE IF EXISTS `{$safe}`" );
			++$count;
		}
		return $count;
	}
}
