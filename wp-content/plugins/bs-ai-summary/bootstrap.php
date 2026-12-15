<?php
/**
 * Plugin bootstrap: loads the classes and starts the controllers.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

use BlazingSun\AiSummary\Controller\AdminController;
use BlazingSun\AiSummary\Controller\PublicController;
use BlazingSun\AiSummary\Controller\SettingsController;
use BlazingSun\AiSummary\Service\AiSummaryService;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

add_action(
	'plugins_loaded',
	static function (): void {
		$bs_ai_summary_file = __DIR__ . '/bs-ai-summary.php';

		( new PublicController( new AiSummaryService(), $bs_ai_summary_file ) )->register();
		if ( is_admin() ) {
			( new AdminController( $bs_ai_summary_file ) )->register();
			( new SettingsController( $bs_ai_summary_file ) )->register();
		}
	}
);
