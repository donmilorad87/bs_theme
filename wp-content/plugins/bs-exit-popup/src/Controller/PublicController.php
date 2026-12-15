<?php
/**
 * Public site: prints the page's exit popup and loads its script.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

namespace BlazingSun\ExitPopup\Controller;

use BlazingSun\ExitPopup\Service\PopupService;
use BlazingSun\ExitPopup\Service\Settings;
use WP_Post;

/**
 * The popup is the same for every visitor of a page (so the page can be
 * cached); whether and when it opens is decided in the browser.
 */
final class PublicController {

	/**
	 * Markup of the popup, rendered before the page head so the styles of its blocks are loaded.
	 *
	 * @var string
	 */
	private string $content = '';

	/**
	 * Popup shown on this request; null when there is none.
	 *
	 * @var WP_Post|null
	 */
	private ?WP_Post $popup = null;

	/**
	 * True when an editor opened the page to look at a popup.
	 *
	 * @var bool
	 */
	private bool $preview = false;

	/**
	 * Constructor.
	 *
	 * @param PopupService $service     Finds the popup of a page.
	 * @param string       $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly PopupService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'prepare' ) );
		add_action( 'wp_footer', array( $this, 'render' ) );
	}

	/**
	 * Finds the popup of this request, renders its blocks and loads the styles and the script.
	 */
	public function prepare(): void {
		$popup_id = $this->popup_id();
		// get_post( 0 ) would return the page being viewed.
		$popup = $popup_id > 0 ? get_post( $popup_id ) : null;
		if ( ! $popup instanceof WP_Post || '' === trim( $popup->post_content ) ) {
			return;
		}
		$this->popup   = $popup;
		$this->content = do_blocks( $popup->post_content );

		$dir = dirname( $this->plugin_file );
		wp_enqueue_style( 'bs-exit-popup', plugins_url( 'assets/css/popup.css', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/css/popup.css' ) );
		wp_register_script_module( 'bs-exit-popup/exit-intent', plugins_url( 'assets/js/public/ExitIntent.js', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/js/public/ExitIntent.js' ) );
		wp_register_script_module( 'bs-exit-popup/view', plugins_url( 'assets/js/public/view.js', $this->plugin_file ), array( 'bs-exit-popup/exit-intent' ), (string) filemtime( $dir . '/assets/js/public/view.js' ) );
		wp_enqueue_script_module( 'bs-exit-popup/view' );
	}

	/**
	 * Prints the popup, closed, at the end of the page.
	 */
	public function render(): void {
		if ( null === $this->popup ) {
			return;
		}
		$bs_exit_popup = array(
			'title'    => get_the_title( $this->popup ),
			'content'  => $this->content,
			'settings' => Settings::get(),
			'preview'  => $this->preview,
		);

		require dirname( $this->plugin_file ) . '/templates/public/popup.php';
	}

	/**
	 * The popup to print: the one an editor asked to preview, else the one of the page being viewed.
	 */
	private function popup_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview; the capability check below decides.
		$preview = isset( $_GET[ SettingsController::PREVIEW_ARG ] ) ? absint( wp_unslash( $_GET[ SettingsController::PREVIEW_ARG ] ) ) : 0;
		if ( $preview > 0 && $this->service->is_popup( $preview, false ) && current_user_can( 'edit_post', $preview ) ) {
			$this->preview = true;

			return $preview;
		}

		return is_singular() ? $this->service->popup_for( (int) get_queried_object_id() ) : 0;
	}
}
