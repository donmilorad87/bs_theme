<?php
/**
 * Uninstall: deletes the settings and the related pages stored on every page.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

use BlazingSun\RelatedPages\Service\RelatedPagesService;
use BlazingSun\RelatedPages\Service\Settings;

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/autoload.php';

delete_post_meta_by_key( RelatedPagesService::META );
delete_option( Settings::OPTION );
