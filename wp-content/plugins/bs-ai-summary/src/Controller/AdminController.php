<?php
/**
 * Post edit screen: hide the buttons on a page, or give it its own assistants and question.
 *
 * @package BlazingSun\AiSummary
 */

declare(strict_types=1);

namespace BlazingSun\AiSummary\Controller;

use BlazingSun\AiSummary\Service\Settings;
use WP_Post;

/**
 * Meta box on the post types that show the buttons; saved together with the post.
 */
final class AdminController {

	private const NONCE_ACTION = 'bs_ai_summary_meta';
	private const NONCE_FIELD  = 'bs_ai_summary_nonce';
	private const FIELD        = 'bs_ai_summary_hidden';
	private const FIELD_CUSTOM = 'bs_ai_summary_custom';
	private const FIELD_PAGE   = 'bs_ai_summary_page';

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
	 * Adds the meta box to the post types chosen in the settings.
	 */
	public function add_meta_box(): void {
		$post_types = Settings::get()['post_types'];
		if ( array() === $post_types ) {
			return;
		}
		add_meta_box( 'bs-ai-summary', __( 'BS AI Summary', 'bs-ai-summary' ), array( $this, 'render_meta_box' ), $post_types, 'side' );
	}

	/**
	 * Prints the meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$page_meta     = get_post_meta( (int) $post->ID, Settings::META_PAGE, true );
		$bs_ai_summary = array(
			'hidden'       => '1' === get_post_meta( (int) $post->ID, Settings::META_HIDDEN, true ),
			'custom'       => is_array( $page_meta ) && array() !== $page_meta,
			// What the page uses now: its own values, or the site-wide ones as a starting point.
			'page'         => Settings::for_page( Settings::get(), $page_meta ),
			'field'        => self::FIELD,
			'field_custom' => self::FIELD_CUSTOM,
			'field_page'   => self::FIELD_PAGE,
			'nonce_action' => self::NONCE_ACTION,
			'nonce_field'  => self::NONCE_FIELD,
		);

		require dirname( $this->plugin_file ) . '/templates/admin/meta-box.php';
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

		if ( empty( $_POST[ self::FIELD ] ) ) {
			delete_post_meta( $post_id, Settings::META_HIDDEN );
		} else {
			update_post_meta( $post_id, Settings::META_HIDDEN, '1' );
		}

		if ( empty( $_POST[ self::FIELD_CUSTOM ] ) || ! isset( $_POST[ self::FIELD_PAGE ] ) ) {
			delete_post_meta( $post_id, Settings::META_PAGE );

			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::sanitize_page() whitelists the assistants and cleans the question.
		update_post_meta( $post_id, Settings::META_PAGE, Settings::sanitize_page( wp_unslash( $_POST[ self::FIELD_PAGE ] ) ) );
	}
}
