<?php
/**
 * Plugin bootstrap: loads the classes and starts the controllers.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

use BlazingSun\Authors\Controller\AdminController;
use BlazingSun\Authors\Controller\AuthorController;
use BlazingSun\Authors\Controller\BlockController;
use BlazingSun\Authors\Controller\PublicController;
use BlazingSun\Authors\Controller\SettingsController;
use BlazingSun\Authors\Service\AuthorshipService;
use BlazingSun\Authors\Service\SchemaService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

$bs_authors_file = __DIR__ . '/bs-authors.php';

// The author pages get their addresses (/authors/<name>/) the next time WordPress builds its rewrite rules.
register_activation_hook( $bs_authors_file, static fn() => delete_option( 'rewrite_rules' ) );
register_deactivation_hook( $bs_authors_file, static fn() => delete_option( 'rewrite_rules' ) );

add_action(
	'plugins_loaded',
	static function () use ( $bs_authors_file ): void {
		$authorship = new AuthorshipService();

		( new AuthorController( $bs_authors_file ) )->register();
		( new BlockController( $bs_authors_file ) )->register();
		( new PublicController( $authorship, new SchemaService() ) )->register();
		if ( is_admin() ) {
			( new AdminController( $bs_authors_file ) )->register();
			( new SettingsController( $bs_authors_file ) )->register();
		}
	}
);
