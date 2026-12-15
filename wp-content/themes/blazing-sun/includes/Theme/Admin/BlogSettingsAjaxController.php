<?php
/**
 * BlogSettingsAjaxController — save handler for the Blog admin tab.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

use BlazingSun\Seo\Admin\AjaxRequestParser;

final class BlogSettingsAjaxController {

	private const NONCE_ACTION = 'bs_admin_save_blog_settings_nonce';

	public function __construct(
		private readonly AjaxRequestParser $parser,
		private readonly BlogCommentsSync $blog_comments,
	) {}

	public function save(): void {
		$this->parser->verify( self::NONCE_ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify() checked nonce; JSON decoded below.
		$raw     = isset( $_POST['input'] ) ? wp_unslash( $_POST['input'] ) : '{}';
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $decoded ) ) {
			$decoded = array();
		}

		$comments_disabled = isset( $decoded['comments_disabled'] ) && (bool) $decoded['comments_disabled'];
		set_theme_mod( 'bs_blog_comments_disabled', $comments_disabled );

		$blog_enabled = (bool) bs_normalize_boolean( get_theme_mod( 'bs_blog_enabled', true ) );
		$this->blog_comments->apply( $blog_enabled, $comments_disabled );

		wp_send_json_success( array( 'message' => __( 'Blog settings saved.', 'blazing-sun' ) ) );
	}
}
