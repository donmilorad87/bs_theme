<?php
/**
 * Hidden login: applies the LoginGate rules to the current request.
 *
 * Recovery when the secret address is lost: add
 * `define( 'BS_DISABLE_LOGIN_GATE', true );` to wp-config.php.
 *
 * @package BlazingSun\Security
 */

declare(strict_types=1);

namespace BlazingSun\Security;

use BlazingSun\Hooks\HookSubscriberInterface;

final class LoginGateSubscriber implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		return array(
			// After init, so the "not found" page has its blocks and patterns; still before wp-login.php and wp-admin do anything.
			'wp_loaded'      => array( 'guard', 0 ),
			'xmlrpc_enabled' => 'allow_xmlrpc_logins',
		);
	}

	/** The secret address, or '' when the gate is off. */
	public static function active_slug(): string {
		if ( defined( 'BS_DISABLE_LOGIN_GATE' ) && BS_DISABLE_LOGIN_GATE ) {
			return '';
		}
		if ( '1' !== (string) get_option( LoginGate::OPTION_ENABLED, '' ) ) {
			return '';
		}

		return (string) get_option( LoginGate::OPTION_SLUG, '' );
	}

	/** XML-RPC accepts passwords too, so it would be a way around the hidden login form. */
	public function allow_xmlrpc_logins( mixed $enabled ): bool {
		return '' === self::active_slug() ? (bool) $enabled : false;
	}

	public function guard(): void {
		$slug = self::active_slug();
		if ( '' === $slug || ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() ) {
			return;
		}

		// /admin, /login and /dashboard would otherwise redirect to the real login address.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );

		$page      = (string) ( $GLOBALS['pagenow'] ?? '' );
		$logged_in = is_user_logged_in();
		$has_pass  = $this->has_valid_cookie( $slug, time() );

		$decision = LoginGate::decide(
			array(
				'slug'         => $slug,
				'path'         => $this->request_path(),
				'is_login'     => 'wp-login.php' === $page,
				// admin-ajax.php and admin-post.php also serve visitors' forms.
				'is_admin'     => is_admin() && ! wp_doing_ajax() && 'admin-post.php' !== $page,
				'logged_in'    => $logged_in,
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compared with a fixed list.
				'action'       => isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '',
				'cookie_valid' => $has_pass,
			),
		);

		if ( LoginGate::OPEN === $decision ) {
			$this->open( $slug, $logged_in );
		}
		if ( LoginGate::BLOCK === $decision ) {
			$this->block();
		}

		// Keep the pass alive while staff work, so the "session expired" login box still opens.
		if ( $logged_in && is_admin() && current_user_can( 'edit_posts' ) && ! $this->has_valid_cookie( $slug, time() + intdiv( LoginGate::LIFETIME_SEC, 2 ) ) ) {
			$this->send_cookie( $slug );
		}
	}

	private function has_valid_cookie( string $slug, int $at ): bool {
		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___COOKIE -- login and wp-admin are never page-cached.
		$token = isset( $_COOKIE[ LoginGate::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ LoginGate::COOKIE ] ) ) : '';

		return LoginGate::is_valid_token( $token, $at, $slug, wp_salt( 'auth' ) );
	}

	/** Request path below the site root, without slashes at the ends. */
	private function request_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		if ( '' !== $home && str_starts_with( $path . '/', $home . '/' ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}

		return $path;
	}

	private function send_cookie( string $slug ): void {
		if ( headers_sent() ) {
			return;
		}
		$expires_at = time() + LoginGate::LIFETIME_SEC;

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie -- set only on the secret address and in wp-admin, which are never page-cached.
		setcookie(
			LoginGate::COOKIE,
			LoginGate::token( $expires_at, $slug, wp_salt( 'auth' ) ),
			array(
				'expires'  => $expires_at,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				// Lax, not Strict: the redirect that follows a link from an e-mail must still carry the cookie.
				'samesite' => 'Lax',
			),
		);
	}

	/** The secret address: hand out the pass and go to the login form. */
	private function open( string $slug, bool $logged_in ): never {
		$this->send_cookie( $slug );
		nocache_headers();
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		wp_safe_redirect( $logged_in ? admin_url() : wp_login_url() );
		exit;
	}

	/** Answer exactly like an address that does not exist. */
	private function block(): never {
		global $wp_query;

		status_header( 404 );
		nocache_headers();
		$wp_query->set_404();
		// In wp-admin this old hook is still attached and prints a notice the real "not found" page does not have.
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		// is_admin() asks the current screen first. Without this a blocked /wp-admin/ address would render
		// the page the admin way (other styles) and so look different from a real "not found" page.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the request ends a few lines below.
		$GLOBALS['current_screen'] = new class() {
			public function in_admin(): bool {
				return false;
			}
		};

		// Let WordPress load the theme's 404 template the usual way, so the page is built like any other missing page.
		if ( ! defined( 'WP_USE_THEMES' ) ) {
			define( 'WP_USE_THEMES', true );
		}
		require ABSPATH . WPINC . '/template-loader.php';
		exit;
	}
}
