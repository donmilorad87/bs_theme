<?php
/**
 * Error log of the marketplace.
 *
 * @package BlazingSun\StoreMarketplace
 */

declare(strict_types=1);

namespace BlazingSun\StoreMarketplace\Service;

/**
 * One place that writes "[bs-store-marketplace] …" lines.
 */
final class Log {

	/**
	 * Writes a line to the PHP error log.
	 *
	 * @param string $message What failed, with ids.
	 */
	public static function write( string $message ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failure must leave a trace.
		error_log( '[bs-store-marketplace] ' . $message );
	}
}
