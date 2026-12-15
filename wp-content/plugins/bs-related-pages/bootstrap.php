<?php
/**
 * Plugin bootstrap: loads the classes and starts the controllers.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

use BlazingSun\RelatedPages\Controller\AdminController;
use BlazingSun\RelatedPages\Controller\BlockController;
use BlazingSun\RelatedPages\Controller\SettingsController;
use BlazingSun\RelatedPages\Service\RelatedPagesService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		$bs_related_pages_file = __DIR__ . '/bs-related-pages.php';

		( new BlockController( $bs_related_pages_file ) )->register();
		if ( is_admin() ) {
			( new AdminController( new RelatedPagesService(), $bs_related_pages_file ) )->register();
			( new SettingsController( $bs_related_pages_file ) )->register();
		}
	}
);
