<?php
/**
 * Saves the Security admin page (admin-post.php).
 *
 * @package BlazingSun\Security\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Security\Admin;

use BlazingSun\Security\LoginGate;
use InvalidArgumentException;

final class SecurityAdminController {

	public const ACTION = 'bs_admin_save_security';

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change security settings.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'save';
		$raw_slug  = isset( $_POST['bs_login_gate_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['bs_login_gate_slug'] ) ) : '';
		$enable    = isset( $_POST['bs_login_gate_enabled'] );

		// The result travels in the address: transients do not survive the redirect when the object cache is per-request.
		wp_safe_redirect( admin_url( 'admin.php?page=bs-security&bs_notice=' . $this->save( $operation, $raw_slug, $enable ) ) );
		exit;
	}

	/** @return string Result code; security-settings.php turns it into a message. */
	private function save( string $operation, string $raw_slug, bool $enable ): string {
		if ( 'generate' === $operation ) {
			$raw_slug = LoginGate::generate_slug();
		}

		if ( '' === $raw_slug && ! $enable ) {
			update_option( LoginGate::OPTION_ENABLED, '0' );
			update_option( LoginGate::OPTION_SLUG, '' );
			return 'off';
		}

		try {
			$slug = LoginGate::normalize_slug( $raw_slug );
		} catch ( InvalidArgumentException $e ) {
			return 'invalid';
		}
		if ( null !== get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) ) ) {
			return 'taken';
		}

		update_option( LoginGate::OPTION_SLUG, $slug );
		update_option( LoginGate::OPTION_ENABLED, $enable ? '1' : '0' );

		return $enable ? 'on' : 'saved';
	}
}
