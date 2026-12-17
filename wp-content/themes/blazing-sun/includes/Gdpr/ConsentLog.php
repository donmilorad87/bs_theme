<?php
/**
 * ConsentLog — the `bs_gdpr_consents` table: one row each time a visitor
 * saves cookie choices, kept as proof of consent (GDPR Art. 7(1)): the
 * server-issued consent id, the action, the allowed services (`choices`)
 * and whole categories, the consent and policy versions, a hash of the
 * banner text shown, locale, page path, shortened IP and user agent.
 * Rows from before these columns existed have them empty.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class ConsentLog {

	/** Most rows one read returns (admin table, CSV download, profile page). */
	public const MAX_ROWS = 5000;
	public const ACTIONS  = array( 'accept_all', 'reject_all', 'save', 'withdraw', 'gpc' );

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
			user_id bigint(20) unsigned NULL DEFAULT NULL,
			action varchar(20) NOT NULL DEFAULT 'save',
			choices text NOT NULL,
			categories text NULL,
			version int unsigned NOT NULL DEFAULT 1,
			policy_version int unsigned NULL DEFAULT NULL,
			banner_hash varchar(64) NOT NULL DEFAULT '',
			locale varchar(20) NOT NULL DEFAULT '',
			page varchar(255) NOT NULL DEFAULT '',
			ip varchar(45) NULL DEFAULT NULL,
			user_agent varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) {$wpdb->get_charset_collate()};"
		);
		// dbDelta changes column types, never NULL-ability: tables from before v1 need these to accept NULL (anonymised proof).
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table name from $wpdb->prefix; schema change.
		$wpdb->query( "ALTER TABLE {$this->table()} MODIFY user_id bigint(20) unsigned NULL DEFAULT NULL, MODIFY ip varchar(45) NULL DEFAULT NULL" );
	}

	public function drop_table(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- table name is built from $wpdb->prefix; schema change.
		$wpdb->query( "DROP TABLE IF EXISTS {$this->table()}" );
	}

	/**
	 * Stores one decision.
	 *
	 * @param array{consent_id:string,user_id:int,action:string,services:array<int,string>,categories:array<int,string>,version:int,policy_version:?int,banner_hash:string,locale:string,page:string,ip:string,user_agent:string} $proof What was decided and in which context.
	 */
	public function record( array $proof ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
		$inserted = $wpdb->insert(
			$this->table(),
			array(
				'consent_id'     => $proof['consent_id'],
				'user_id'        => $proof['user_id'] > 0 ? $proof['user_id'] : null,
				'action'         => $proof['action'],
				'choices'        => implode( ',', $proof['services'] ),
				'categories'     => implode( ',', $proof['categories'] ),
				'version'        => $proof['version'],
				'policy_version' => $proof['policy_version'],
				'banner_hash'    => $proof['banner_hash'],
				'locale'         => $proof['locale'],
				'page'           => $proof['page'],
				'ip'             => wp_privacy_anonymize_ip( $proof['ip'] ),
				'user_agent'     => substr( $proof['user_agent'], 0, 255 ),
				'created_at'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		if ( false === $inserted ) {
			GdprSchema::log_write_failure( 'insert', $this->table() );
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

	/**
	 * Erasure keeps the proof but cuts the link to the person (spec §7.1):
	 * user id and IP are cleared.
	 *
	 * @return int Rows anonymised.
	 */
	public function anonymise_for_user( int $user_id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$this->table()} SET user_id = NULL, ip = NULL WHERE user_id = %d", $user_id ) );
	}

	/**
	 * Admin search. Every filter is optional.
	 *
	 * @param array{consent_id?:string,user_id?:int,from?:string,to?:string} $filters Y-m-d dates.
	 * @return array<int,array<string,string>>
	 */
	public function search( array $filters, int $limit ): array {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $filters['consent_id'] ) ) {
			$where[] = 'consent_id = %s';
			$args[]  = $filters['consent_id'];
		}
		if ( ! empty( $filters['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$args[]  = $filters['user_id'];
		}
		if ( ! empty( $filters['from'] ) ) {
			$where[] = 'created_at >= %s';
			$args[]  = $filters['from'] . ' 00:00:00';
		}
		if ( ! empty( $filters['to'] ) ) {
			$where[] = 'created_at <= %s';
			$args[]  = $filters['to'] . ' 23:59:59';
		}
		$args[] = min( max( 1, $limit ), self::MAX_ROWS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom theme table; the WHERE parts are fixed strings with placeholders.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d', $args ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @return array<string,string>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Deletes records older than the retention period.
	 *
	 * @return int Rows deleted.
	 */
	public function prune( int $months ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $months * MONTH_IN_SECONDS ) ) );
	}
}
