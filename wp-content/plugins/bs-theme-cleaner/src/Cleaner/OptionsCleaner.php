<?php
/**
 * Removes Blazing Sun options + theme mods + widget options.
 *
 * @package BlazingSun\Cleaner
 */

declare(strict_types=1);

namespace BlazingSun\Cleaner\Cleaner;

use wpdb;

final class OptionsCleaner {

	/** Hard-coded option keys outside the bs_* prefix space (legacy widgets, theme mods). */
	private const EXTRA_OPTION_NAMES = array(
		'theme_mods_blazing-sun',
		'sidebars_widgets',
		'widget_bs_company_info',
		'widget_bs_contact_point',
		'widget_bs_social_icons',
		'widget_bs_menu',
		'widget_ct_menu',
	);

	public function __construct(
		private readonly wpdb $wpdb,
	) {}

	public function run(): int {
		$removed  = $this->delete_bs_prefixed();
		$removed += $this->delete_extra();
		return $removed;
	}

	private function delete_bs_prefixed(): int {
		$sql = $this->wpdb->prepare(
			'DELETE FROM %i WHERE option_name LIKE %s',
			$this->wpdb->options,
			$this->wpdb->esc_like( 'bs_' ) . '%'
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only one-shot cleanup; SQL is prepared via $this->wpdb->prepare() above (sniff cannot follow DI chain).
		$result = $this->wpdb->query( $sql );
		return is_numeric( $result ) ? (int) $result : 0;
	}

	private function delete_extra(): int {
		$placeholders = implode( ',', array_fill( 0, count( self::EXTRA_OPTION_NAMES ), '%s' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is a hard-coded list of %s tokens; sniff cannot count interpolated tokens.
		$sql = $this->wpdb->prepare(
			"DELETE FROM %i WHERE option_name IN ({$placeholders})",
			$this->wpdb->options,
			...self::EXTRA_OPTION_NAMES
		);
		// phpcs:enable
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only; values bound via prepare() above.
		$result = $this->wpdb->query( $sql );
		return is_numeric( $result ) ? (int) $result : 0;
	}
}
