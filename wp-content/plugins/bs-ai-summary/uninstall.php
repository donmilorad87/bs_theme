<?php
/**
 * Uninstall: deletes the settings and the per-page choices.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

use BlazingSun\AiSummary\Service\Settings;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

delete_option( Settings::OPTION );
delete_post_meta_by_key( Settings::META_HIDDEN );
delete_post_meta_by_key( Settings::META_PAGE );
