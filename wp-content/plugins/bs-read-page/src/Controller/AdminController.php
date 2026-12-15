<?php
/**
 * Editor side: the "Read Page" meta box and its AJAX endpoints.
 *
 * @package BlazingSun\ReadPage
 */

declare(strict_types=1);

namespace BlazingSun\ReadPage\Controller;

use BlazingSun\ReadPage\Service\ReadPageService;
use RuntimeException;
use WP_Post;

/**
 * Connects the service to templates/admin/meta-box.php.
 */
final class AdminController {

	public const NONCE_ACTION = 'bs_read_page';

	private const POST_TYPES = array( 'post', 'page' );

	/**
	 * Admin script modules: id suffix => [file, imports].
	 */
	private const MODULES = array(
		'admin-ajax-client' => array( 'assets/js/admin/classes/AjaxClient.js', array() ),
		'admin-meta-box'    => array( 'assets/js/admin/classes/MetaBox.js', array() ),
		'admin'             => array( 'assets/js/admin/bootstrap.js', array( 'bs-read-page/admin-ajax-client', 'bs-read-page/admin-meta-box' ) ),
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
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_bs_read_page_toggle', array( $this, 'handle_toggle' ) );
		add_action( 'wp_ajax_bs_read_page_generate', array( $this, 'handle_generate' ) );
		add_action( 'wp_ajax_bs_read_page_status', array( $this, 'handle_status' ) );
		add_action( 'wp_ajax_bs_read_page_text', array( $this, 'handle_text' ) );
	}

	/**
	 * Adds the meta box to posts and pages.
	 */
	public function add_meta_box(): void {
		add_meta_box( 'bs-read-page', __( 'Read Page', 'bs-read-page' ), array( $this, 'render_meta_box' ), self::POST_TYPES, 'side' );
	}

	/**
	 * Prints the meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$bs_read_page = array(
			'post_id'      => (int) $post->ID,
			'view'         => $this->service->admin_view( (int) $post->ID ),
			'configured'   => $this->service->is_configured(),
			'browser'      => $this->service->uses_browser_voice(),
			'text'         => $this->service->preview_text( (int) $post->ID ),
			'instructions' => $this->service->instructions( (int) $post->ID ),
			'ajax_url'     => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( self::NONCE_ACTION ),
		);

		require dirname( $this->plugin_file ) . '/templates/admin/meta-box.php';
	}

	/**
	 * Loads the meta box script on the post edit screens only.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || null === $screen || ! in_array( $screen->post_type, self::POST_TYPES, true ) ) {
			return;
		}

		foreach ( self::MODULES as $name => list( $path, $dependencies ) ) {
			$file = dirname( $this->plugin_file ) . '/' . $path;
			wp_register_script_module(
				'bs-read-page/' . $name,
				plugins_url( $path, $this->plugin_file ),
				$dependencies,
				is_readable( $file ) ? (string) filemtime( $file ) : '1.0.0'
			);
		}
		wp_enqueue_script_module( 'bs-read-page/admin' );
	}

	/**
	 * AJAX: switch the player on or off.
	 */
	public function handle_toggle(): void {
		$post_id = $this->authorized_post_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorized_post_id().
		$state = isset( $_POST['state'] ) && '1' === sanitize_key( wp_unslash( $_POST['state'] ) );

		try {
			$this->service->set_state( $post_id, $state );
		} catch ( RuntimeException $error ) {
			wp_send_json_error( array( 'message' => $error->getMessage() ), 500 );
		}
		wp_send_json_success( $this->service->admin_view( $post_id ) );
	}

	/**
	 * AJAX: start generating the audio.
	 */
	public function handle_generate(): void {
		$post_id = $this->authorized_post_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorized_post_id().
		if ( isset( $_POST['instructions'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in authorized_post_id().
			$this->service->set_instructions( $post_id, sanitize_textarea_field( wp_unslash( $_POST['instructions'] ) ) );
		}

		try {
			$this->service->queue( $post_id );
		} catch ( RuntimeException $error ) {
			wp_send_json_error( array( 'message' => $error->getMessage() ), 400 );
		}
		wp_send_json_success( $this->service->admin_view( $post_id ) );
	}

	/**
	 * AJAX: report how the generation is going.
	 */
	public function handle_status(): void {
		wp_send_json_success( $this->service->admin_view( $this->authorized_post_id() ) );
	}

	/**
	 * AJAX: scan the saved page again and return the text that will be read.
	 */
	public function handle_text(): void {
		wp_send_json_success( array( 'text' => $this->service->preview_text( $this->authorized_post_id() ) ) );
	}

	/**
	 * Checks the nonce and that the user may edit the post. Ends the request
	 * with a JSON error otherwise.
	 *
	 * @return int The post id from the request.
	 */
	private function authorized_post_id(): int {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to change this page.', 'bs-read-page' ) ), 403 );
		}

		return $post_id;
	}
}
