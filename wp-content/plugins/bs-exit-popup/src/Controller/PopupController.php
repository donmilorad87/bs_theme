<?php
/**
 * The "exit popup" content type.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

namespace BlazingSun\ExitPopup\Controller;

use BlazingSun\ExitPopup\Service\PopupService;

/**
 * Registers the `bs_exit_popup` post type: a popup is written in the block
 * editor like a page, but has no address of its own.
 */
final class PopupController {

	/**
	 * Only administrators: a popup can show on every page of the site.
	 */
	private const CAPABILITY = 'manage_options';

	/**
	 * Hooks into WordPress.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Registers the content type.
	 */
	public function register_post_type(): void {
		$capabilities = array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' );

		register_post_type(
			PopupService::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Exit Popups', 'bs-exit-popup' ),
					'singular_name' => __( 'Exit Popup', 'bs-exit-popup' ),
					'add_new_item'  => __( 'Add Exit Popup', 'bs-exit-popup' ),
					'edit_item'     => __( 'Edit Exit Popup', 'bs-exit-popup' ),
					'not_found'     => __( 'No exit popups yet.', 'bs-exit-popup' ),
				),
				'public'              => false,
				'show_ui'             => true,
				// No menu entry of its own: popups are listed on the BS Exit Popup page.
				'show_in_menu'        => false,
				// The block editor loads and saves through the REST API.
				'show_in_rest'        => true,
				'supports'            => array( 'title', 'editor', 'revisions' ),
				'capabilities'        => array_fill_keys( $capabilities, self::CAPABILITY ),
				'map_meta_cap'        => false,
				'exclude_from_search' => true,
			)
		);
	}
}
