<?php
/**
 * Sidebar Meta Registration
 *
 * The page settings of the layout ("Page layout" panel of the block editor),
 * on pages and posts:
 * - bs_layout_left / bs_layout_right: '' (as the global setting), 'show', 'hide';
 * - bs_layout_left_content / bs_layout_right_content: '' (global sidebar) or 'page'
 *   (the page's own "BS Sidebar Content" block);
 * - bs_layout_full_width: '' or 'on'.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Sidebar;

final class SidebarMeta {

	/** Meta key → allowed non-empty values. */
	public const KEYS = array(
		'bs_layout_left'          => array( 'show', 'hide' ),
		'bs_layout_right'         => array( 'show', 'hide' ),
		'bs_layout_left_content'  => array( 'page' ),
		'bs_layout_right_content' => array( 'page' ),
		'bs_layout_full_width'    => array( 'on' ),
	);

	private const POST_TYPES = array( 'page', 'post' );

	/**
	 * Register the layout post meta for pages and posts (hooked on `init`).
	 */
	public static function register_meta(): void {
		foreach ( self::POST_TYPES as $post_type ) {
			foreach ( array_keys( self::KEYS ) as $meta_key ) {
				register_post_meta(
					$post_type,
					$meta_key,
					array(
						'type'              => 'string',
						'default'           => '',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => static fn( mixed $value ): string => self::sanitize( $meta_key, $value ),
						'auth_callback'     => static fn( mixed $allowed, mixed $key, mixed $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
					)
				);
			}
		}
	}

	/**
	 * An allowed value of a key, else '' (inherit).
	 */
	public static function sanitize( string $meta_key, mixed $value ): string {
		$clean = is_string( $value ) ? sanitize_key( $value ) : '';

		return in_array( $clean, self::KEYS[ $meta_key ] ?? array(), true ) ? $clean : '';
	}
}
