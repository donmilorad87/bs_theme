<?php
/**
 * Plugin bootstrap: loads the classes and starts the controller. The plugin only works in wp-admin.
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

use BlazingSun\MediaCleanup\Controller\AdminController;
use BlazingSun\MediaCleanup\Service\CleanupService;
use BlazingSun\MediaCleanup\Service\Scanner;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! is_admin() ) {
			return;
		}
		global $wpdb;

		( new AdminController( new CleanupService( new Scanner( $wpdb ) ), __DIR__ . '/bs-media-cleanup.php' ) )->register();
	}
);
