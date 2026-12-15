<?php
/**
 * Uninstall: deletes the last scan and the keep list. Media is not touched.
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

use BlazingSun\MediaCleanup\Service\CleanupService;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

delete_option( CleanupService::OPTION_SCAN );
delete_option( CleanupService::OPTION_KEEP );
