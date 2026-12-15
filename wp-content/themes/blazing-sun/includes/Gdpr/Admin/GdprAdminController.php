<?php
/**
 * Saves the GDPR admin page (admin-post.php).
 *
 * @package BlazingSun\Gdpr\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr\Admin;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\GdprSettings;

final class GdprAdminController {

	public const ACTION        = 'bs_admin_save_gdpr';
	public const EXPORT_ACTION = 'bs_admin_export_gdpr_log';
	public const TABS          = array( 'categories', 'banner', 'compliance', 'log', 'requests' );

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change GDPR settings.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised in GdprSettings::sanitize(); script snippets are kept raw on purpose and only for users with unfiltered_html.
		$raw = isset( $_POST['bs_gdpr'] ) && is_array( $_POST['bs_gdpr'] ) ? wp_unslash( $_POST['bs_gdpr'] ) : array();

		update_option( GdprSettings::OPTION, GdprSettings::sanitize( $raw, current_user_can( 'unfiltered_html' ) ) );

		$tab = isset( $_POST['bs_gdpr_tab'] ) ? sanitize_key( wp_unslash( $_POST['bs_gdpr_tab'] ) ) : '';
		$tab = in_array( $tab, self::TABS, true ) ? $tab : self::TABS[0];

		wp_safe_redirect( admin_url( 'admin.php?page=bs-gdpr&bs_saved=1&bs_tab=' . $tab ) );
		exit;
	}

	/** Downloads the consent log (proof of consent) as CSV. */
	public function export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export the consent log.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( self::EXPORT_ACTION );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="consent-log-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$fields = array( 'created_at', 'consent_id', 'user_id', 'choices', 'version', 'ip' );
		echo esc_html( implode( ',', $fields ) ) . "\n";
		foreach ( ( new ConsentLog() )->recent( ConsentLog::MAX_ROWS ) as $row ) {
			$line = array();
			foreach ( $fields as $field ) {
				// Quoted, and never starting with a character a spreadsheet would run as a formula.
				$line[] = '"' . str_replace( '"', '""', ltrim( (string) ( $row[ $field ] ?? '' ), '=+-@' ) ) . '"';
			}
			echo implode( ',', $line ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, not HTML.
		}
		exit;
	}
}
