<?php
/**
 * Shared bits of the Notifications screens: the capability + nonce check of a form, the redirect with a notice,
 * and the notice texts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Admin\Pages;

use BlazingSun\Store\Controller\AdminController;

/**
 * Static helpers; no state.
 */
final class NotifyAdmin {

	/**
	 * Stops unless the user may manage the store and the form's nonce is valid.
	 *
	 * @param string $action Nonce action.
	 */
	public static function guard( string $action ): void {
		if ( ! current_user_can( AdminController::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage the store.', 'bs-store' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to a screen with a notice.
	 *
	 * @param string                   $slug   Screen slug.
	 * @param string                   $notice saved, sent, failed, deleted.
	 * @param array<string,string|int> $args   More query arguments.
	 */
	public static function back( string $slug, string $notice, array $args = array() ): void {
		wp_safe_redirect( add_query_arg( array( 'page' => $slug ) + $args + array( 'bs_store_notice' => $notice ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Notice of the current request.
	 *
	 * @param string $detail Extra text (a test result), '' for none.
	 * @return array{type:string,text:string}|null
	 */
	public static function notice( string $detail = '' ): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- picks a fixed text.
		$code = isset( $_GET['bs_store_notice'] ) ? sanitize_key( wp_unslash( $_GET['bs_store_notice'] ) ) : '';
		$text = match ( $code ) {
			'saved'   => __( 'Saved.', 'bs-store' ),
			'sent'    => __( 'Sent.', 'bs-store' ),
			'reset'   => __( 'Back to the default texts.', 'bs-store' ),
			'keys'    => __( 'New keys made. Browsers that subscribed before must subscribe again.', 'bs-store' ),
			'failed'  => __( 'That did not work.', 'bs-store' ),
			default   => '',
		};
		if ( '' === $text ) {
			return null;
		}

		return array(
			'type' => 'failed' === $code ? 'error' : 'success',
			'text' => trim( $text . ' ' . $detail ),
		);
	}

	/**
	 * Keeps the outcome of a test send for the next page view of this user (transients do not last on every host).
	 *
	 * @param string $text Outcome.
	 */
	public static function remember( string $text ): void {
		update_user_meta( get_current_user_id(), '_bs_store_notify_result', mb_substr( $text, 0, 500 ) );
	}

	/**
	 * The kept outcome, once.
	 */
	public static function recall(): string {
		$user = get_current_user_id();
		$text = (string) get_user_meta( $user, '_bs_store_notify_result', true );
		if ( '' !== $text ) {
			delete_user_meta( $user, '_bs_store_notify_result' );
		}

		return $text;
	}
}
