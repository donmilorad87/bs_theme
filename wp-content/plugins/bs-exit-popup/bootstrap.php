<?php
/**
 * Plugin bootstrap: loads the classes and starts the controllers.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

use BlazingSun\ExitPopup\Controller\AdminController;
use BlazingSun\ExitPopup\Controller\PopupController;
use BlazingSun\ExitPopup\Controller\PublicController;
use BlazingSun\ExitPopup\Controller\SettingsController;
use BlazingSun\ExitPopup\Service\PopupService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		$bs_exit_popup_file = __DIR__ . '/bs-exit-popup.php';
		$service            = new PopupService();

		( new PopupController() )->register();
		if ( is_admin() ) {
			( new AdminController( $bs_exit_popup_file ) )->register();
			( new SettingsController( $bs_exit_popup_file ) )->register();

			return;
		}
		( new PublicController( $service, $bs_exit_popup_file ) )->register();
	}
);
