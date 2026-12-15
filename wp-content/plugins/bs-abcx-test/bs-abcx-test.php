<?php
/**
 * Plugin Name: BS A/B/C/…/X Test
 * Description: Splits visitors evenly between two or more pages and counts landings and conversions (clicks on a chosen element), total and unique.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 8.6
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 * Text Domain: bs-abcx-test
 *
 * @package BlazingSun\AbcxTest
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bootstrap.php';
