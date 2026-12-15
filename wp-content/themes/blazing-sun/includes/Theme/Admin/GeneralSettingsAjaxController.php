<?php
/**
 * GeneralSettingsAjaxController — writes the General admin tab's
 * feature toggles and keeps three downstream pieces in sync:
 *   - `default_comment_status` / `default_ping_status` (via BlogCommentsSync)
 *   - `bs_jwt_auth.enabled` (via AuthPagesManager)
 *   - the login, register, forgot-password + profile page set per language
 *   - the GDPR consent log table, created the first time GDPR is switched on
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Seo\Admin\AjaxRequestParser;

final class GeneralSettingsAjaxController {

	private const NONCE_ACTION        = 'bs_admin_save_general_settings_nonce';
	private const MIN_THROTTLE_LIMIT  = 1;
	private const MAX_THROTTLE_LIMIT  = 200;
	private const MIN_THROTTLE_WINDOW = 1;
	private const MAX_THROTTLE_WINDOW = 1440;

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly AuthPagesManager $auth_pages,
		private readonly BlogCommentsSync $blog_comments,
		private readonly ConsentLog $consents,
	) {}

	public function save(): void {
		$this->parser->verify( self::NONCE_ACTION );
		$decoded = $this->decode_raw_input();

		$back_to_top             = isset( $decoded['back_to_top_enabled'] ) && (bool) $decoded['back_to_top_enabled'];
		$topbar_enabled          = array_key_exists( 'topbar_enabled', $decoded ) ? (bool) $decoded['topbar_enabled'] : true;
		$theme_toggle_enabled    = array_key_exists( 'theme_toggle_enabled', $decoded ) ? (bool) $decoded['theme_toggle_enabled'] : true;
		$user_management_enabled = array_key_exists( 'user_management_enabled', $decoded )
			? (bool) $decoded['user_management_enabled']
			: (bool) bs_normalize_boolean( get_theme_mod( 'bs_user_management_enabled', true ) );
		$languages_enabled       = array_key_exists( 'languages_enabled', $decoded )
			? (bool) $decoded['languages_enabled']
			: (bool) bs_normalize_boolean( get_theme_mod( 'bs_languages_enabled', true ) );
		$blog_enabled            = array_key_exists( 'blog_enabled', $decoded )
			? (bool) $decoded['blog_enabled']
			: (bool) bs_normalize_boolean( get_theme_mod( 'bs_blog_enabled', true ) );
		$email_enabled           = array_key_exists( 'email_enabled', $decoded )
			? (bool) $decoded['email_enabled']
			: (bool) bs_normalize_boolean( get_option( 'bs_email_enabled', 'on' ) );
		$search_enabled          = array_key_exists( 'search_enabled', $decoded )
			? (bool) $decoded['search_enabled']
			: (bool) bs_normalize_boolean( get_option( 'bs_search_enabled', '1' ) );

		$gdpr_enabled = array_key_exists( 'gdpr_enabled', $decoded )
			? (bool) $decoded['gdpr_enabled']
			: GdprSettings::enabled();

		$throttle_limit  = $this->clamp_throttle( $decoded['contact_throttle_limit'] ?? null, get_option( 'bs_contact_throttle_limit', 5 ), self::MIN_THROTTLE_LIMIT, self::MAX_THROTTLE_LIMIT );
		$throttle_window = $this->clamp_throttle( $decoded['contact_throttle_window'] ?? null, get_option( 'bs_contact_throttle_window', 1 ), self::MIN_THROTTLE_WINDOW, self::MAX_THROTTLE_WINDOW );

		set_theme_mod( 'bs_back_to_top_enabled', $back_to_top );
		set_theme_mod( 'bs_topbar_enabled', $topbar_enabled );
		set_theme_mod( 'bs_theme_toggle_enabled', $theme_toggle_enabled );
		set_theme_mod( 'bs_user_management_enabled', $user_management_enabled );
		set_theme_mod( 'bs_languages_enabled', $languages_enabled );
		set_theme_mod( 'bs_blog_enabled', $blog_enabled );
		update_option( 'bs_email_enabled', $email_enabled ? 'on' : 'off' );
		update_option( 'bs_search_enabled', $search_enabled ? '1' : '0' );
		if ( $gdpr_enabled && ! GdprSettings::enabled() ) {
			$this->consents->create_table();
		}
		update_option( GdprSettings::OPTION_ENABLED, $gdpr_enabled ? '1' : '0' );
		update_option( 'bs_contact_throttle_limit', $throttle_limit );
		update_option( 'bs_contact_throttle_window', $throttle_window );

		$comments_disabled = (bool) bs_normalize_boolean( get_theme_mod( 'bs_blog_comments_disabled', false ), false );
		$this->blog_comments->apply( $blog_enabled, $comments_disabled );

		$this->auth_pages->sync_jwt_enabled( $user_management_enabled );
		if ( $user_management_enabled ) {
			$this->auth_pages->ensure();
		} else {
			$this->auth_pages->remove();
		}

		wp_send_json_success( array( 'message' => __( 'General settings saved.', 'blazing-sun' ) ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function decode_raw_input(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() already checked nonce; JSON decoded field-by-field below.
		$raw = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '{}';
		if ( ! is_string( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	private function clamp_throttle( mixed $raw, mixed $previous, int $min, int $max ): int {
		$value = null === $raw ? absint( $previous ) : absint( $raw );
		if ( $value < $min ) {
			return $min;
		}
		if ( $value > $max ) {
			return $max;
		}
		return $value;
	}
}
