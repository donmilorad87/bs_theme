<?php
/**
 * The "Authors" content type and its profile box.
 *
 * @package BlazingSun\Authors
 */

declare(strict_types=1);

namespace BlazingSun\Authors\Controller;

use BlazingSun\Authors\Model\Author;
use WP_Post;

/**
 * Registers the `bs_author` post type (title = name, content = biography,
 * featured image = photo) and saves the profile fields with the post.
 */
final class AuthorController {

	private const NONCE_ACTION = 'bs_authors_profile';
	private const NONCE_FIELD  = 'bs_authors_profile_nonce';
	private const FIELD        = 'bs_authors_profile';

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
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'add_meta_boxes_' . Author::POST_TYPE, array( $this, 'add_meta_box' ) );
		add_action( 'save_post_' . Author::POST_TYPE, array( $this, 'save' ) );
	}

	/**
	 * Registers the content type. Every author has a public page; its address is the `url` of the person in schema.org data.
	 */
	public function register_post_type(): void {
		register_post_type(
			Author::POST_TYPE,
			array(
				'labels'       => array(
					'name'                  => __( 'Authors', 'bs-authors' ),
					'singular_name'         => __( 'Author', 'bs-authors' ),
					'add_new_item'          => __( 'Add Author', 'bs-authors' ),
					'edit_item'             => __( 'Edit Author', 'bs-authors' ),
					'search_items'          => __( 'Search Authors', 'bs-authors' ),
					'not_found'             => __( 'No authors yet.', 'bs-authors' ),
					'featured_image'        => __( 'Photo', 'bs-authors' ),
					'set_featured_image'    => __( 'Set photo', 'bs-authors' ),
					'remove_featured_image' => __( 'Remove photo', 'bs-authors' ),
				),
				'public'       => true,
				'has_archive'  => true,
				'rewrite'      => array( 'slug' => 'authors' ),
				// No menu entry of its own: authors are listed on the BS Authors page.
				'show_in_menu' => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
			)
		);
	}

	/**
	 * Adds the profile box.
	 */
	public function add_meta_box(): void {
		add_meta_box( 'bs-authors-profile', __( 'Profile', 'bs-authors' ), array( $this, 'render_meta_box' ), Author::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Prints the profile box.
	 *
	 * @param WP_Post $post Author being edited.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$bs_authors = array(
			'profile'      => Author::sanitize_profile( get_post_meta( (int) $post->ID, Author::META, true ) ),
			'field'        => self::FIELD,
			'nonce_action' => self::NONCE_ACTION,
			'nonce_field'  => self::NONCE_FIELD,
		);

		require dirname( $this->plugin_file ) . '/templates/admin/author-meta-box.php';
	}

	/**
	 * Saves the profile when the author is saved from its edit screen.
	 *
	 * @param int $post_id Author being saved.
	 */
	public function save( $post_id ): void {
		$post_id = (int) $post_id;
		$nonce   = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		// No nonce: saved from somewhere else (quick edit, REST, cron) and the profile stays as it is.
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Author::sanitize_profile() whitelists and cleans every field.
		$profile = Author::sanitize_profile( isset( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array() );

		$author = new Author();
		$author->set_id( $post_id );
		$author->set_job_title( $profile['job_title'] );
		$author->set_description( $profile['description'] );
		$author->set_roles( $profile['roles'] );
		$author->set_socials( $profile['socials'] );
		$author->set_expertise( $profile['expertise'] );
		$author->save();
	}
}
