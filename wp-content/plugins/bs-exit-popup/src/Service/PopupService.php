<?php
/**
 * Which exit popup a page shows.
 *
 * @package BlazingSun\ExitPopup
 */

declare(strict_types=1);

namespace BlazingSun\ExitPopup\Service;

use WP_Post;

/**
 * A popup is a `bs_exit_popup` post built in the block editor. A page shows
 * the popup chosen on its edit screen, no popup when it says so, or the
 * default popup from the settings.
 */
final class PopupService {

	public const POST_TYPE = 'bs_exit_popup';

	/**
	 * Value of Settings::META_POPUP for "no popup on this page".
	 */
	public const NONE = 'none';

	/**
	 * The popup of a page; 0 when it shows none.
	 *
	 * @param int $post_id Page or post.
	 */
	public function popup_for( int $post_id ): int {
		$post     = get_post( $post_id );
		$settings = Settings::get();
		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, $settings['post_types'], true ) ) {
			return 0;
		}
		$choice = get_post_meta( $post_id, Settings::META_POPUP, true );
		if ( self::NONE === $choice ) {
			return 0;
		}
		// A chosen popup that was unpublished or deleted since: the page follows the default again.
		foreach ( array( absint( $choice ), $settings['default_popup'] ) as $popup_id ) {
			if ( $this->is_popup( $popup_id ) ) {
				return $popup_id;
			}
		}

		return 0;
	}

	/**
	 * Whether a post is an exit popup.
	 *
	 * @param int  $popup_id       Post ID.
	 * @param bool $published_only False to accept drafts too (previews).
	 */
	public function is_popup( int $popup_id, bool $published_only = true ): bool {
		$post = $popup_id > 0 ? get_post( $popup_id ) : null;

		return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && ( ! $published_only || 'publish' === $post->post_status );
	}
}
