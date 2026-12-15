<?php
/**
 * Public side: the player above the content and the background job.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Controller;

use BlazingSun\ReadPage\Service\ReadPageService;
use BlazingSun\ReadPage\Service\Settings;

/**
 * Connects the service to templates/public/player.php.
 */
final class PublicController {

	public const STORE = 'bs/read-page';

	private const STYLE_HANDLE = 'bs-read-page-player';

	/**
	 * Frontend script modules: id suffix => [file, imports].
	 */
	private const MODULES = array(
		'clock'  => array( 'assets/js/public/clock.js', array() ),
		'view'   => array( 'assets/js/public/view.js', array( '@wordpress/interactivity', 'bs-read-page/clock' ) ),
		'speech' => array( 'assets/js/public/speech.js', array() ),
	);

	/**
	 * Constructor.
	 *
	 * @param ReadPageService $service     Business logic.
	 * @param string          $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly ReadPageService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// After wpautop (10) and shortcodes (11), so the player markup is not reformatted.
		add_filter( 'the_content', array( $this, 'prepend_player' ), 20 );
		add_action( ReadPageService::CRON_HOOK, array( $this->service, 'generate' ) );
		add_action( 'before_delete_post', array( $this->service, 'forget' ) );
	}

	/**
	 * Loads the player's style and script only on pages that show a player.
	 */
	public function enqueue_assets(): void {
		$view = is_singular() ? $this->service->player_view( (int) get_queried_object_id() ) : null;
		if ( null === $view ) {
			return;
		}

		wp_enqueue_style( self::STYLE_HANDLE, plugins_url( 'assets/css/player.css', $this->plugin_file ), array(), $this->version( 'assets/css/player.css' ) );
		foreach ( self::MODULES as $name => list( $path, $dependencies ) ) {
			wp_register_script_module( 'bs-read-page/' . $name, plugins_url( $path, $this->plugin_file ), $dependencies, $this->version( $path ) );
		}
		wp_enqueue_script_module( Settings::ENGINE_BROWSER === $view['engine'] ? 'bs-read-page/speech' : 'bs-read-page/view' );
	}

	/**
	 * Puts the player above the main content of the page being viewed.
	 *
	 * @param string $content Post content.
	 */
	public function prepend_player( $content ): string {
		$content = (string) $content;
		$post_id = (int) get_the_ID();
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || get_queried_object_id() !== $post_id ) {
			return $content;
		}

		$bs_read_page = $this->service->player_view( $post_id );
		if ( null === $bs_read_page ) {
			return $content;
		}

		ob_start();
		if ( Settings::ENGINE_BROWSER === $bs_read_page['engine'] ) {
			require dirname( $this->plugin_file ) . '/templates/public/speech-player.php';

			return (string) ob_get_clean() . $content;
		}
		require dirname( $this->plugin_file ) . '/templates/public/player.php';

		return wp_interactivity_process_directives( (string) ob_get_clean() ) . $content;
	}

	/**
	 * File modification time as the asset version.
	 *
	 * @param string $path Path relative to the plugin folder.
	 */
	private function version( string $path ): string {
		$file = dirname( $this->plugin_file ) . '/' . $path;

		return is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0';
	}
}
