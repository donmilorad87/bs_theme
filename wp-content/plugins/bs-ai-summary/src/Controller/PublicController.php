<?php
/**
 * Public side: the buttons above the content.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

namespace BlazingSun\AiSummary\Controller;

use BlazingSun\AiSummary\Service\AiSummaryService;
use BlazingSun\AiSummary\Service\Settings;

/**
 * Connects the service to templates/public/buttons.php.
 */
final class PublicController {

	private const STYLE_HANDLE = 'bs-ai-summary';
	private const STYLE_PATH   = 'assets/css/buttons.css';

	/**
	 * Constructor.
	 *
	 * @param AiSummaryService $service     Business logic.
	 * @param string           $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly AiSummaryService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		// After wpautop (10) and shortcodes (11), so the markup is not reformatted; before BS Read Page (20), so its player stays on top.
		add_filter( 'the_content', array( $this, 'prepend_buttons' ), 19 );
	}

	/**
	 * Loads the style only on pages that show the buttons.
	 */
	public function enqueue_assets(): void {
		if ( ! is_singular() || array() === $this->links( (int) get_queried_object_id() ) ) {
			return;
		}
		$file = dirname( $this->plugin_file ) . '/' . self::STYLE_PATH;
		wp_enqueue_style( self::STYLE_HANDLE, plugins_url( self::STYLE_PATH, $this->plugin_file ), array(), is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0' );
	}

	/**
	 * Puts the buttons above the main content of the page being viewed.
	 *
	 * @param string $content Post content.
	 */
	public function prepend_buttons( $content ): string {
		$content = (string) $content;
		$post_id = (int) get_the_ID();
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() || get_queried_object_id() !== $post_id ) {
			return $content;
		}
		$links = $this->links( $post_id );
		if ( array() === $links ) {
			return $content;
		}
		$heading       = Settings::get()['heading'];
		$bs_ai_summary = array(
			'heading' => '' !== $heading ? $heading : __( 'Summarize with AI', 'bs-ai-summary' ),
			'links'   => $links,
		);

		ob_start();
		require dirname( $this->plugin_file ) . '/templates/public/buttons.php';

		return (string) ob_get_clean() . $content;
	}

	/**
	 * The links of a published post, or none when it does not show the buttons.
	 *
	 * @param int $post_id Post ID.
	 * @return list<array{key:string,label:string,url:string}>
	 */
	private function links( int $post_id ): array {
		$settings = Settings::for_page( Settings::get(), get_post_meta( $post_id, Settings::META_PAGE, true ) );
		$hidden   = '1' === get_post_meta( $post_id, Settings::META_HIDDEN, true );
		if ( 'publish' !== get_post_status( $post_id ) || ! $this->service->should_show( (string) get_post_type( $post_id ), $hidden, $settings ) ) {
			return array();
		}
		$permalink = get_permalink( $post_id );

		return $this->service->links( is_string( $permalink ) ? $permalink : '', $settings );
	}
}
