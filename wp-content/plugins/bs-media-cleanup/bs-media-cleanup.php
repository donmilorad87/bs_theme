<?php
/**
 * Plugin Name: BS Media Cleanup
 * Description: Finds Media Library files nothing on the site refers to and deletes the ones you tick — from this server and, when the Blazing Sun theme copies media to a CDN bucket, from that bucket too.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 8.6
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 * Text Domain: bs-media-cleanup
 *
 * @package BlazingSun\MediaCleanup
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bootstrap.php';
