<?php
/**
 * BlogCommentsSync — syncs WordPress native comment options when the
 * theme's blog module is disabled or comments are explicitly turned off.
 *
 * Tiny collaborator extracted from ThemeSettings::sync_blog_comments_setting
 * so both General and Blog admin tabs can reuse the same logic.
 *
 * @package BlazingSun\Theme\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Admin;

final class BlogCommentsSync {

	public function apply( bool $blog_enabled, bool $comments_disabled ): void {
		$should_disable = ! $blog_enabled || $comments_disabled;
		$value          = $should_disable ? 'closed' : 'open';

		update_option( 'default_comment_status', $value );
		update_option( 'default_ping_status', $value );
	}
}
