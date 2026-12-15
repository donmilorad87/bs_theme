<?php
/**
 * Uninstall: drops the menu table.
 *
 * @package BlazingSun\MegaMenu
 */

declare(strict_types=1);

use BlazingSun\MegaMenu\Database\Migrator;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

global $wpdb;

( new Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
