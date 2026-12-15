<?php
/**
 * Plugin Name: BS Authors
 * Description: Authors and fact checkers as their own content type. Every page gets an author and a fact checker (a default, or its own choice), shown by the "BS Author Info" and "BS Author Section" blocks and tied to the page in its schema.org data.
 * Version: 1.0.0
 * Requires at least: 6.7
 * Requires PHP: 8.6
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 * Text Domain: bs-authors
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bootstrap.php';
