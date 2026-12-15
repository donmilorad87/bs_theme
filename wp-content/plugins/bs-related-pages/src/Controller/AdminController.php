<?php
/**
 * Post edit screen: the related pages of that page.
 *
 * @package BlazingSun\RelatedPages
 */

declare(strict_types=1);

namespace BlazingSun\RelatedPages\Controller;

use BlazingSun\RelatedPages\Service\RelatedPagesService;
use WP_Post;

/**
 * Meta box on pages and posts; saved together with the post.
 */
final class AdminController {

	private const NONCE_ACTION = 'bs_related_pages_meta';
	private const NONCE_FIELD  = 'bs_related_pages_nonce';
	private const FIELD        = 'bs_related_pages';

	/**
	 * Most pages offered in the box.
	 */
	private const MAX_CHOICES = 500;

	/**
	 * Constructor.
	 *
	 * @param RelatedPagesService $service     Reads and cleans the related pages.
	 * @param string              $plugin_file Absolute path of the main plugin file.
	 */
	public function __construct(
		private readonly RelatedPagesService $service,
		private readonly string $plugin_file
	) {}

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'save_post', array( $this, 'save' ) );
	}

	/**
	 * Adds the meta box.
	 */
	public function add_meta_box(): void {
		add_meta_box( 'bs-related-pages', __( 'BS Related Pages', 'bs-related-pages' ), array( $this, 'render_meta_box' ), RelatedPagesService::post_types(), 'normal' );
	}

	/**
	 * Prints the meta box.
	 *
	 * @param WP_Post $post Post being edited.
	 */
	public function render_meta_box( WP_Post $post ): void {
		$settings = $this->service->settings( (int) $post->ID );
		$choices  = array();
		$pages    = get_posts(
			array(
				'post_type'        => RelatedPagesService::post_types(),
				'post_status'      => 'publish',
				'posts_per_page'   => self::MAX_CHOICES,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		foreach ( $pages as $page ) {
			if ( (int) $page->ID !== (int) $post->ID ) {
				$choices[ (int) $page->ID ] = $page;
			}
		}
		// Chosen pages first, in their saved order.
		$chosen = array_intersect_key( array_flip( $settings['pages'] ), $choices );
		foreach ( array_keys( $chosen ) as $id ) {
			$chosen[ $id ] = $choices[ $id ];
		}

		$bs_related_pages = array(
			'settings'     => $settings,
			'choices'      => $chosen + $choices,
			'max'          => RelatedPagesService::MAX_PAGES,
			'field'        => self::FIELD,
			'nonce_action' => self::NONCE_ACTION,
			'nonce_field'  => self::NONCE_FIELD,
		);

		require dirname( $this->plugin_file ) . '/templates/admin/meta-box.php';
	}

	/**
	 * Loads the box's styles and its search field on the edit screens that have the box.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || null === $screen || ! in_array( $screen->post_type, RelatedPagesService::post_types(), true ) ) {
			return;
		}
		$dir = dirname( $this->plugin_file );

		wp_enqueue_style( 'bs-related-pages-admin', plugins_url( 'assets/css/admin.css', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/css/admin.css' ) );
		wp_register_script_module( 'bs-related-pages/admin-page-filter', plugins_url( 'assets/js/admin/classes/PageFilter.js', $this->plugin_file ), array(), (string) filemtime( $dir . '/assets/js/admin/classes/PageFilter.js' ) );
		wp_register_script_module( 'bs-related-pages/admin', plugins_url( 'assets/js/admin/bootstrap.js', $this->plugin_file ), array( 'bs-related-pages/admin-page-filter' ), (string) filemtime( $dir . '/assets/js/admin/bootstrap.js' ) );
		wp_enqueue_script_module( 'bs-related-pages/admin' );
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

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- RelatedPagesService::sanitize() casts the IDs and cleans the link texts.
		$settings = RelatedPagesService::sanitize( isset( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array() );
		if ( ! $settings['hide'] && ! $settings['custom'] ) {
			// Nothing of its own: the page follows the default.
			delete_post_meta( $post_id, RelatedPagesService::META );

			return;
		}
		update_post_meta( $post_id, RelatedPagesService::META, $settings );
	}
}
