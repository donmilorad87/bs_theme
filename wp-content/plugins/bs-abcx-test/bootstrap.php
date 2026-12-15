<?php
/**
 * Plugin bootstrap: loads the classes, installs the tables on activation and starts the controllers.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

use BlazingSun\AbcxTest\Controller\AdminController;
use BlazingSun\AbcxTest\Controller\PublicController;
use BlazingSun\AbcxTest\Database\Migrator;
use BlazingSun\AbcxTest\Service\TestService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

register_activation_hook(
	__DIR__ . '/bs-abcx-test.php',
	static function (): void {
		global $wpdb;
		( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		$plugin_file = __DIR__ . '/bs-abcx-test.php';
		$service     = new TestService();

		( new PublicController( $service, $plugin_file ) )->register();
		if ( is_admin() ) {
			( new AdminController( $service, $plugin_file ) )->register();
		}
	}
);
