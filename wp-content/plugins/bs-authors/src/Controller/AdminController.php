<?php
/**
 * Post edit screen: the author and the fact checker of that page.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Controller;

use BlazingSun\Authors\Model\Author;
use BlazingSun\Authors\Service\Settings;
use WP_Post;

/**
 * Meta box on the content types chosen in the settings; saved together with the post.
 */
final class AdminController {

	private const NONCE_ACTION       = 'bs_authors_page';
	private const NONCE_FIELD        = 'bs_authors_page_nonce';
	private const FIELD_AUTHOR       = 'bs_authors_author';
	private const FIELD_FACT_CHECKER = 'bs_authors_fact_checker';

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
		add_meta_box( 'bs-authors', __( 'BS Authors', 'bs-authors' ), array( $this, 'render_meta_box' ), $post_types, 'side' );
	}

	/**
	 * Prints the meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$settings   = Settings::get();
		$bs_authors = array(
			'settings'     => $settings,
			'people'       => array(
				self::FIELD_AUTHOR       => array(
					'label'   => __( 'Author', 'bs-authors' ),
					'chosen'  => absint( get_post_meta( (int) $post->ID, Settings::META_AUTHOR, true ) ),
					'default' => Author::find( $settings['default_author'] ),
					'options' => Author::all( Author::ROLE_AUTHOR ),
				),
				self::FIELD_FACT_CHECKER => array(
					'label'   => __( 'Fact checker', 'bs-authors' ),
					'chosen'  => absint( get_post_meta( (int) $post->ID, Settings::META_FACT_CHECKER, true ) ),
					'default' => Author::find( $settings['default_fact_checker'] ),
					'options' => Author::all( Author::ROLE_FACT_CHECKER ),
				),
			),
			'nonce_action' => self::NONCE_ACTION,
			'nonce_field'  => self::NONCE_FIELD,
			'settings_url' => SettingsController::url( 'settings' ),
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

		$fields = array(
			self::FIELD_AUTHOR       => array( Settings::META_AUTHOR, Author::ROLE_AUTHOR ),
			self::FIELD_FACT_CHECKER => array( Settings::META_FACT_CHECKER, Author::ROLE_FACT_CHECKER ),
		);
		foreach ( $fields as $field => list( $meta, $role ) ) {
			$person = Author::find( isset( $_POST[ $field ] ) ? absint( wp_unslash( $_POST[ $field ] ) ) : 0 );
			// Nobody, or somebody who cannot have this role: the page follows the default.
			if ( null === $person || ! $person->has_role( $role ) ) {
				delete_post_meta( $post_id, $meta );
				continue;
			}
			update_post_meta( $post_id, $meta, $person->get_id() );
		}
	}
}
