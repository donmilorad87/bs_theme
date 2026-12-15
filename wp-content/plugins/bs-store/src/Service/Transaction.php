<?php
/**
 * One database transaction around a piece of work.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use Throwable;
use wpdb;

/**
 * Commits when the work returns, rolls back and rethrows when it throws. Do not call code that starts its own
 * transaction (StockManager) from inside: MySQL would commit this one early.
 */
final class Transaction {

	/**
	 * Runs work in a transaction.
	 *
	 * @param wpdb     $db   WordPress database object.
	 * @param callable $work The work; throw to roll back.
	 * @return mixed What the work returned.
	 * @throws Throwable What the work threw, after the rollback.
	 */
	public static function run( wpdb $db, callable $work ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
		$db->query( 'START TRANSACTION' );
		try {
			$result = $work();
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
			$db->query( 'ROLLBACK' );
			throw $e;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction control.
		$db->query( 'COMMIT' );

		return $result;
	}
}
