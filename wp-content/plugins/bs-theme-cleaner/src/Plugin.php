<?php
/**
 * Plugin composition root.
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner;

use BlazingSun\Cleaner\Admin\ToolsPage;
use BlazingSun\Cleaner\Cleaner\ContactDataCleaner;
use BlazingSun\Cleaner\Cleaner\MediaCleaner;
use BlazingSun\Cleaner\Cleaner\OptionsCleaner;
use BlazingSun\Cleaner\Cleaner\TableCleaner;
use wpdb;

final class Plugin {

	public static function boot(): void {
		add_action( 'plugins_loaded', array( self::class, 'register' ), 10, 0 );
	}

	public static function register(): void {
		global $wpdb;
		if ( ! $wpdb instanceof wpdb ) {
			return;
		}

		$prefix      = new TablePrefix( $wpdb );
		$coordinator = new CleanupCoordinator(
			media:   new MediaCleaner( $wpdb, $prefix ),
			tables:  new TableCleaner( $wpdb, $prefix ),
			options: new OptionsCleaner( $wpdb ),
			contact: new ContactDataCleaner(),
		);

		( new ToolsPage( $coordinator ) )->register();
	}
}
