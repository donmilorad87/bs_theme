<?php
/**
 * Plugin Name: BS Read Page
 * Description: Turns a post or page into audio with OpenAI text-to-speech and shows a "listen to this article" player above the content.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 8.6
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 * Text Domain: bs-read-page
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bootstrap.php';
