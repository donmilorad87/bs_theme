<?php
/**
 * SubscriberVisibilitySubscriber — auth-flow + admin-bar hiding
 * callbacks for the "subscriber" role.
 *
 * - `allow_bs_auth_cookie_auth`: lets cookie-authenticated
 *   users through the blazing-sun-auth REST namespace even when the page
 *   nonce has expired.
 * - `hide_admin_bar_for_subscribers`: filter-level admin-bar suppression.
 * - `force_hide_admin_bar_for_subscribers`: belt-and-braces render-time
 *   hook cleanup to catch plugins that re-enable the admin bar late.
 *
 * @package BlazingSun\Theme\Auth
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Auth;

use BlazingSun\Hooks\HookSubscriberInterface;
use WP_Error;
use WP_User;

final class SubscriberVisibilitySubscriber implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		return array(
			'rest_authentication_errors' => array( 'allow_bs_auth_cookie_auth', 100, 1 ),
			'show_admin_bar'             => array( 'hide_admin_bar_for_subscribers', 1000, 1 ),
			'wp'                         => array( 'force_hide_admin_bar_for_subscribers', 0 ),
		);
	}

	public function allow_bs_auth_cookie_auth( mixed $result ): mixed {
		if ( ! ( $result instanceof WP_Error ) ) {
			return $result;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- read-only URI inspection for namespace match.
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$rest_prefix = rest_get_url_prefix();

		$matches_namespace = false !== strpos( $request_uri, $rest_prefix . '/blazing-sun-auth/v1/' )
			|| false !== strpos( $request_uri, '?rest_route=/blazing-sun-auth/v1/' );
		if ( ! $matches_namespace ) {
			return $result;
		}

		if ( 'rest_cookie_invalid_nonce' !== $result->get_error_code() ) {
			return $result;
		}

		return get_current_user_id() > 0 ? true : $result;
	}

	public function hide_admin_bar_for_subscribers( mixed $show ): bool {
		$show = (bool) $show;
		$user = wp_get_current_user();
		if ( $user instanceof WP_User && $user->exists() && in_array( 'subscriber', (array) $user->roles, true ) ) {
			return false;
		}
		return $show;
	}

	public function force_hide_admin_bar_for_subscribers(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$user = wp_get_current_user();
		if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
			return;
		}
		if ( ! in_array( 'subscriber', (array) $user->roles, true ) ) {
			return;
		}
		show_admin_bar( false );
		remove_action( 'wp_footer', 'wp_admin_bar_render', 1000 );
		remove_action( 'wp_body_open', 'wp_admin_bar_render' );
	}
}
