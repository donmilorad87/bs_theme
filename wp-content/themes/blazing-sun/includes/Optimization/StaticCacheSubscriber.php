<?php
/**
 * StaticCacheSubscriber — keeps the static HTML cache full and fresh.
 *
 *  - Fills it: the first anonymous visit of a page saves its HTML, so every
 *    page becomes static without a crawl ("Generate" just does it up front).
 *  - Empties it: any change that can alter a public page clears the whole
 *    cache (menus, headers and listings appear on every page).
 *  - Refreshes it twice a day, so form security tokens in the HTML never expire.
 *
 * @package BlazingSun\Optimization
 */

declare(strict_types=1);

namespace BlazingSun\Optimization;

use BlazingSun\Hooks\HookSubscriberInterface;

final class StaticCacheSubscriber implements HookSubscriberInterface {

	private const CRON_HOOK = 'bs_static_cache_refresh';

	private const MIN_HTML_BYTES = 255;

	/** Theme options that are written during normal page views or by this cache itself. */
	private const IGNORED_OPTIONS = array( 'bs_static_cache_meta', 'bs_cdn_settings' );

	public function get_subscribed_hooks(): array {
		return array(
			'init'                      => array( 'schedule_refresh' ),
			self::CRON_HOOK             => array( 'purge' ),
			'template_redirect'         => array( 'start_capture', 9999 ),
			'transition_post_status'    => array( 'on_post_status', 10, 3 ),
			'deleted_post'              => array( 'purge' ),
			'wp_update_nav_menu'        => array( 'purge' ),
			'customize_save_after'      => array( 'purge' ),
			'switch_theme'              => array( 'purge' ),
			'transition_comment_status' => array( 'purge' ),
			'comment_post'              => array( 'on_comment_post', 10, 2 ),
			'updated_option'            => array( 'on_option_updated', 10, 1 ),
			// A setting saved for the first time is added, not updated.
			'added_option'              => array( 'on_option_updated', 10, 1 ),
		);
	}

	public function schedule_refresh(): void {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );
		if ( StaticCacheGenerator::is_enabled() && false === $scheduled ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', self::CRON_HOOK );
		} elseif ( ! StaticCacheGenerator::is_enabled() && false !== $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	public function purge(): void {
		if ( StaticCacheGenerator::is_enabled() ) {
			StaticCacheGenerator::purge();
		}
	}

	public function on_post_status( mixed $new_status, mixed $old_status, mixed $post ): void {
		unset( $post );
		if ( 'publish' === $new_status || 'publish' === $old_status ) {
			$this->purge();
		}
	}

	public function on_comment_post( mixed $comment_id, mixed $approved ): void {
		unset( $comment_id );
		if ( 1 === $approved ) {
			$this->purge();
		}
	}

	public function on_option_updated( mixed $option ): void {
		$name = (string) $option;
		if ( in_array( $name, self::IGNORED_OPTIONS, true ) ) {
			return;
		}
		if ( str_starts_with( $name, 'bs_' ) || str_starts_with( $name, 'bs_' ) || str_starts_with( $name, 'theme_mods_' ) ) {
			$this->purge();
		}
	}

	/**
	 * Buffer the page and save it when it turns out to be a normal public page.
	 */
	public function start_capture(): void {
		if ( ! StaticCacheGenerator::is_enabled() || ! $this->is_public_page() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the path is validated in bs_static_cache_relative_path().
		$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		ob_start(
			static function ( string $html ) use ( $uri ): string {
				if ( 200 === http_response_code() && strlen( $html ) > self::MIN_HTML_BYTES && false !== stripos( $html, '</html>' ) ) {
					StaticCacheGenerator::store( $uri, $html );
				}
				return $html;
			}
		);
	}

	private function is_public_page(): bool {
		require_once __DIR__ . '/static-cache-serve.php';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Recommended -- read-only checks.
		if ( ! bs_static_cache_is_anonymous_read( $_SERVER, $_COOKIE ) || ! empty( $_GET ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return false;
		}
		/* The server prints the dark theme into the HTML for visitors with this cookie; only the default look is shared. */
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with a literal only.
		if ( 'dark' === ( $_COOKIE['bs_theme'] ?? '' ) || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
			return false;
		}
		if ( is_user_logged_in() || is_404() || is_search() || is_feed() || is_preview() || is_customize_preview() ) {
			return false;
		}
		return ! ( is_singular() && post_password_required() );
	}
}
