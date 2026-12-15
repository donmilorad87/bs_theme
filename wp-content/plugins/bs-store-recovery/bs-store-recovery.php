<?php
/**
 * Plugin Name: BS Abandoned Carts
 * Description: Abandoned carts and abandoned checkouts for BS Store: who left products in a cart or did not finish a checkout, reminders by email, SMS or push with an optional voucher, a link that restores the cart, and the revenue the reminders brought back.
 * Version: 0.1.0
 * Requires at least: 6.7
 * Requires PHP: 8.3
 * Requires Plugins: bs-store
 * Author: Blazing Sun
 * License: GPL-2.0-or-later
 * Text Domain: bs-store-recovery
 * Domain Path: /languages
 *
 * @package BlazingSun\StoreRecovery
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/bootstrap.php';
