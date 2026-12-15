<?php
/**
 * Uninstall: drops the plugin's tables.
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

use BlazingSun\AbcxTest\Database\Migrator;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

global $wpdb;

( new Migrator( $wpdb, __DIR__ . '/data' ) )->drop();
