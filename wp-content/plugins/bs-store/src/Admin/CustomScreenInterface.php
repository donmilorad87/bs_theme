<?php
/**
 * Contract of the page class behind a CustomScreen.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin;

use BlazingSun\Store\Service\Configuration;

/**
 * Built once per wp-admin request, so the constructor must not do any work.
 */
interface CustomScreenInterface {

	/**
	 * Constructor.
	 *
	 * @param Configuration $config      Store settings.
	 * @param string        $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct( Configuration $config, string $plugin_file );

	/**
	 * Adds the page's own hooks (admin_post_* form handlers, AJAX actions). Each handler checks AdminController::CAPABILITY and a nonce itself.
	 */
	public function register(): void;

	/**
	 * Prints the page. The capability is already checked.
	 */
	public function render(): void;
}
