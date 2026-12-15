<?php
/**
 * Base class for the files in migrations/{tables,data,seeds}/.
 *
 * A migration file returns an anonymous class extending this one. Throw
 * from up() or down() to report a failure; the migration is then not
 * recorded as run.
 *
 * @package BlazingSun\Database\Migrations
 */

declare(strict_types=1);

namespace BlazingSun\Database\Migrations;

abstract class Migration {

	abstract public function up(): void;

	abstract public function down(): void;

	/** Full name of a theme table, e.g. table( 'orders' ) → wp_bs_orders. */
	protected function table( string $table_key ): string {
		global $wpdb;

		return $wpdb->prefix . 'bs_' . $table_key;
	}
}
