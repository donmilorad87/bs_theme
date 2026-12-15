<?php
/**
 * SiteLogoSyncSubscriber — copies the WordPress site logo into the SEO
 * organization-logo option when the theme's custom_logo changes, but
 * only if the SEO logo is currently empty (so a manually-chosen SEO
 * logo is never overwritten).
 *
 * @package BlazingSun\Theme\Seo
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Seo;

use BlazingSun\Hooks\HookSubscriberInterface;

final class SiteLogoSyncSubscriber implements HookSubscriberInterface {

	public function get_subscribed_hooks(): array {
		$stylesheet = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : 'blazing-sun';
		return array(
			'update_option_theme_mods_' . $stylesheet => array( 'maybe_sync', 10, 2 ),
		);
	}

	public function maybe_sync( mixed $old_value, mixed $new_value ): void {
		if ( ! is_array( $new_value ) ) {
			return;
		}
		$old_logo_id = is_array( $old_value ) && isset( $old_value['custom_logo'] ) ? (int) $old_value['custom_logo'] : 0;
		$new_logo_id = isset( $new_value['custom_logo'] ) ? (int) $new_value['custom_logo'] : 0;

		if ( $new_logo_id === $old_logo_id || $new_logo_id <= 0 ) {
			return;
		}
		if ( '' !== (string) get_option( 'bs_seo_global_org_logo', '' ) ) {
			return;
		}
		$logo_url = wp_get_attachment_url( $new_logo_id );
		if ( is_string( $logo_url ) && '' !== $logo_url ) {
			update_option( 'bs_seo_global_org_logo', esc_url_raw( $logo_url ) );
		}
	}
}
