<?php
/**
 * ConsentLog — the `bs_gdpr_consents` table: one row each time a visitor
 * saves cookie choices, kept as proof of consent (GDPR Art. 7(1)).
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class ConsentLog {

	/** Most rows one read returns (admin table, CSV download, profile page). */
	public const MAX_ROWS = 5000;

	public function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'bs_gdpr_consents';
	}

	public function create_table(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$this->table()} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consent_id char(36) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			choices text NOT NULL,
			version int unsigned NOT NULL DEFAULT 1,
			ip varchar(45) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) {$wpdb->get_charset_collate()};"
		);
	}

	public function drop_table(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is built from $wpdb->prefix; schema change.
		$wpdb->query( "DROP TABLE IF EXISTS {$this->table()}" );
	}

	/**
	 * @param array<int,string> $keys Keys the visitor allowed (empty = rejected all).
	 */
	public function record( string $consent_id, int $user_id, array $keys, int $version, string $ip ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
		$inserted = $wpdb->insert(
			$this->table(),
			array(
				'consent_id' => $consent_id,
				'user_id'    => $user_id,
				'choices'    => implode( ',', $keys ),
				'version'    => $version,
				'ip'         => wp_privacy_anonymize_ip( $ip ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%d', '%s', '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost consent record must leave a trace.
			error_log( 'Blazing Sun GDPR: consent not recorded: ' . $wpdb->last_error );
		}

		return false !== $inserted;
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public function for_user( int $user_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE user_id = %d ORDER BY id DESC LIMIT %d", $user_id, self::MAX_ROWS ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	public function recent( int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} ORDER BY id DESC LIMIT %d", min( $limit, self::MAX_ROWS ) ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	public function delete_for_user( int $user_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom theme table.
		return (int) $wpdb->delete( $this->table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}

	/** Deletes records older than the retention period. */
	public function prune( int $months ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $months * MONTH_IN_SECONDS ) ) );
	}
}
