<?php
/**
 * Plugin bootstrap: loads the classes, installs the table on activation and starts the controllers.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

use BlazingSun\ReadPage\Controller\AdminController;
use BlazingSun\ReadPage\Controller\PublicController;
use BlazingSun\ReadPage\Controller\SettingsController;
use BlazingSun\ReadPage\Database\Migrator;
use BlazingSun\ReadPage\Service\OpenAiSpeechClient;
use BlazingSun\ReadPage\Service\ReadPageService;
use BlazingSun\ReadPage\Service\SpeechClientInterface;
use BlazingSun\ReadPage\Service\TextExtractor;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/autoload.php';

$bs_read_page_file = __DIR__ . '/bs-read-page.php';

register_activation_hook(
	$bs_read_page_file,
	static function (): void {
		global $wpdb;
		( new Migrator( $wpdb, __DIR__ . '/data' ) )->migrate();
	}
);

add_action(
	'plugins_loaded',
	static function () use ( $bs_read_page_file ): void {
		/**
		 * Lets a site swap the text-to-speech provider.
		 *
		 * @param SpeechClientInterface $client Default: OpenAI.
		 */
		$speech = apply_filters( 'bs_read_page_speech_client', new OpenAiSpeechClient() );
		if ( ! $speech instanceof SpeechClientInterface ) {
			$speech = new OpenAiSpeechClient();
		}
		$service = new ReadPageService( $speech, new TextExtractor() );

		( new PublicController( $service, $bs_read_page_file ) )->register();
		if ( is_admin() ) {
			( new AdminController( $service, $bs_read_page_file ) )->register();
			( new SettingsController( $bs_read_page_file ) )->register();
		}
	}
);
