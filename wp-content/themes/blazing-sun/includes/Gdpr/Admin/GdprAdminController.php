<?php
/**
 * Saves the GDPR settings, downloads the consent log and runs the
 * retention task from the GDPR admin page (admin-post.php).
 *
 * @package BlazingSun\Gdpr\Admin
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr\Admin;

use BlazingSun\Gdpr\ConsentLog;
use BlazingSun\Gdpr\Csv;
use BlazingSun\Gdpr\GdprSettings;
use BlazingSun\Gdpr\Retention;

final class GdprAdminController {

	public const ACTION           = 'bs_admin_save_gdpr';
	public const EXPORT_ACTION    = 'bs_admin_export_gdpr_log';
	public const RETENTION_ACTION = 'bs_admin_gdpr_run_retention';
	public const TABS             = array( 'categories', 'banner', 'compliance', 'contacts', 'retention' );
	/** Views of the GDPR page (?bs_view=), the first is the default. */
	public const VIEWS = array( 'dashboard', 'requests', 'log', 'policies', 'register', 'breaches', 'settings' );

	/** Capability and nonce check of every GDPR admin form. */
	public static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage GDPR.', 'blazing-sun' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to a view of the GDPR page with a notice.
	 *
	 * @param array<string,string|int> $args Extra query arguments.
	 */
	public static function back( string $view, array $args = array() ): void {
		wp_safe_redirect( admin_url( 'admin.php?page=bs-gdpr&' . http_build_query( array( 'bs_view' => $view ) + $args ) ) );
		exit;
	}

	public function handle(): void {
		self::guard( self::ACTION );
		// phpcs:disable WordPress.Security.NonceVerification -- guard() checked the nonce.

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised in GdprSettings::sanitize(); script snippets are kept raw on purpose and only for users with unfiltered_html.
		$raw = isset( $_POST['bs_gdpr'] ) && is_array( $_POST['bs_gdpr'] ) ? wp_unslash( $_POST['bs_gdpr'] ) : array();

		update_option( GdprSettings::OPTION, GdprSettings::sanitize( $raw, current_user_can( 'unfiltered_html' ) ) );

		$tab = isset( $_POST['bs_gdpr_tab'] ) ? sanitize_key( wp_unslash( $_POST['bs_gdpr_tab'] ) ) : '';
		$tab = in_array( $tab, self::TABS, true ) ? $tab : self::TABS[0];
		// phpcs:enable

		self::back(
			'settings',
			array(
				'bs_saved' => 1,
				'bs_tab'   => $tab,
			)
		);
	}

	/** Downloads the consent log (proof of consent), filtered like the list, as CSV. */
	public function export(): void {
		self::guard( self::EXPORT_ACTION );

		$filters = GdprAdminData::consent_filters( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- guard() checked the nonce; each filter is validated in consent_filters().
		$fields  = array( 'created_at', 'consent_id', 'user_id', 'action', 'categories', 'choices', 'version', 'policy_version', 'banner_hash', 'locale', 'page', 'ip', 'user_agent' );

		Csv::headers( 'consent-log' );
		echo Csv::line( $fields ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells quoted and formula-safe.
		foreach ( ( new ConsentLog() )->search( $filters, ConsentLog::MAX_ROWS ) as $row ) {
			$line = array();
			foreach ( $fields as $field ) {
				$line[] = $row[ $field ] ?? '';
			}
			echo Csv::line( $line ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells quoted and formula-safe.
		}
		exit;
	}

	/** "Run now" on the Retention tab. */
	public function run_retention(): void {
		self::guard( self::RETENTION_ACTION );
		bs_container()->get( Retention::class )->run();

		self::back(
			'settings',
			array(
				'bs_saved' => 1,
				'bs_tab'   => 'retention',
			)
		);
	}
}
