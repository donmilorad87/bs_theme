<?php
/**
 * Post edit screen: which exit popup that page shows.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

namespace BlazingSun\ExitPopup\Controller;

use BlazingSun\ExitPopup\Service\PopupService;
use BlazingSun\ExitPopup\Service\Settings;
use WP_Post;

/**
 * Meta box on the content types chosen in the settings; saved together with the post.
 */
final class AdminController {

	private const NONCE_ACTION = 'bs_exit_popup_page';
	private const NONCE_FIELD  = 'bs_exit_popup_page_nonce';
	private const FIELD        = 'bs_exit_popup_choice';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct( private readonly string $plugin_file ) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save' ) );
	}

	/**
	 * Adds the meta box to the content types chosen in the settings.
	 */
	public function add_meta_box(): void {
		$post_types = Settings::get()['post_types'];
		if ( array() === $post_types ) {
			return;
		}
		add_meta_box( 'bs-exit-popup', __( 'BS Exit Popup', 'bs-exit-popup' ), array( $this, 'render_meta_box' ), $post_types, 'side' );
	}

	/**
	 * Prints the meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$default       = Settings::get()['default_popup'];
		$bs_exit_popup = array(
			'choice'        => (string) get_post_meta( (int) $post->ID, Settings::META_POPUP, true ),
			'default_title' => ( new PopupService() )->is_popup( $default ) ? get_the_title( $default ) : '',
			'popups'        => SettingsController::popups( array( 'publish' ) ),
			'field'         => self::FIELD,
			'nonce_action'  => self::NONCE_ACTION,
			'nonce_field'   => self::NONCE_FIELD,
		);

		require dirname( $this->plugin_file ) . '/templates/admin/page-meta-box.php';
	}

	/**
	 * Saves the choice when the post is saved from its edit screen.
	 *
	 * @param int $post_id Post being saved.
	 */
	public function save( $post_id ): void {
		$post_id = (int) $post_id;
		$nonce   = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		// No nonce: the post is saved from somewhere else (quick edit, REST, cron) and the choice stays as it is.
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$choice = isset( $_POST[ self::FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::FIELD ] ) ) : '';
		if ( PopupService::NONE === $choice ) {
			update_post_meta( $post_id, Settings::META_POPUP, PopupService::NONE );

			return;
		}
		if ( ( new PopupService() )->is_popup( absint( $choice ) ) ) {
			update_post_meta( $post_id, Settings::META_POPUP, (string) absint( $choice ) );

			return;
		}
		// Anything else: the page follows the default.
		delete_post_meta( $post_id, Settings::META_POPUP );
	}
}
