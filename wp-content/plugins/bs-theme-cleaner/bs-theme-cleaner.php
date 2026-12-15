<?php
/**
 * Plugin Name: BS Theme Cleaner
 * Description: Removes Blazing Sun theme custom tables, options, theme mods, contact CPT data, and imported media.
 * Version: 2.0.0
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/TablePrefix.php';
require_once __DIR__ . '/src/CleanupResult.php';
require_once __DIR__ . '/src/Cleaner/MediaCleaner.php';
require_once __DIR__ . '/src/Cleaner/OptionsCleaner.php';
require_once __DIR__ . '/src/Cleaner/TableCleaner.php';
require_once __DIR__ . '/src/Cleaner/ContactDataCleaner.php';
require_once __DIR__ . '/src/CleanupCoordinator.php';
require_once __DIR__ . '/src/Admin/ToolsPage.php';
require_once __DIR__ . '/src/Plugin.php';

\BlazingSun\Cleaner\Plugin::boot();
