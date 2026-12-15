<?php
/**
 * Plugin bootstrap: loads the classes, installs the table on activation and starts the controllers.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

use BlazingSun\MegaMenu\Controller\AdminController;
use BlazingSun\MegaMenu\Controller\BlockController;
use BlazingSun\MegaMenu\Database\Migrator;
use BlazingSun\MegaMenu\Service\IconLibrary;
use BlazingSun\MegaMenu\Service\MenuService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';
require_once __DIR__ . '/helpers.php';

register_activation_hook(
	__DIR__ . '/bs-mega-menu.php',
	static function (): void {
		global $wpdb;
		( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate();
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		$plugin_file = __DIR__ . '/bs-mega-menu.php';
		$icons       = new IconLibrary( __DIR__ . '/assets/icons' );
		$service     = new MenuService( $icons );

		( new BlockController( $plugin_file ) )->register();
		if ( is_admin() ) {
			( new AdminController( $service, $icons, $plugin_file ) )->register();
		}
	}
);
