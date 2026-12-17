<?php
/**
 * GdprSchema — the GDPR module's tables (spec §2), created with dbDelta so
 * running install() again only adds what is missing.
 *
 * The consent table belongs to ConsentLog; the others are created here:
 * data-subject requests and their events, the Art. 30 register, the
 * Art. 33/34 breach log, policy versions and policy acceptances.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

final class GdprSchema {

	/** Raise when a table definition below changes. */
	public const VERSION        = '2';
	public const VERSION_OPTION = 'bs_gdpr_db_version';
	/** Id of the public "Privacy request" page. */
	public const REQUEST_PAGE_OPTION = 'bs_gdpr_request_page';

	public static function table( string $key ): string {
		global $wpdb;

		return $wpdb->prefix . 'bs_gdpr_' . $key;
	}

	/**
	 * Leaves a trace of a failed write: the operation, the table and the row
	 * id when known. Never $wpdb->last_error: it can quote the row (e-mails, IPs).
	 */
	public static function log_write_failure( string $operation, string $table, int $id = 0 ): void {
		$what = 'update' === $operation && $id > 0 ? "update of row {$id} in {$table}" : "{$operation} into {$table}";
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost GDPR record must leave a trace; no personal data.
		error_log( "Blazing Sun GDPR: {$what} failed." );
	}

	/** Creates or upgrades every GDPR table. */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		( new ConsentLog() )->create_table();
		$charset = $wpdb->get_charset_collate();
		foreach ( self::definitions() as $key => $columns ) {
			dbDelta( 'CREATE TABLE ' . self::table( $key ) . " (\n{$columns}\n) {$charset};" );
		}
		update_option( self::VERSION_OPTION, self::VERSION );
	}

	/**
	 * Does what the GDPR migrations do, once after the theme ships a new
	 * schema: GDPR is on by default, before anyone runs migrations.
	 */
	public static function ensure(): void {
		if ( GdprSettings::enabled() && self::VERSION !== (string) get_option( self::VERSION_OPTION, '' ) ) {
			self::install();
			( new ProcessingRegister() )->seed();
			self::ensure_request_page();
		}
	}

	/**
	 * The public "Privacy request" page with the [bs_privacy_request] form.
	 *
	 * @return int Page id, 0 when it could not be created.
	 */
	public static function ensure_request_page(): int {
		$page = (int) get_option( self::REQUEST_PAGE_OPTION, 0 );
		if ( $page > 0 && 'trash' !== get_post_status( $page ) && false !== get_post_status( $page ) ) {
			return $page;
		}
		$page = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => __( 'Privacy request', 'blazing-sun' ),
				'post_name'    => 'privacy-request',
				'post_content' => "<!-- wp:shortcode -->\n[bs_privacy_request]\n<!-- /wp:shortcode -->",
			),
			true
		);
		if ( is_wp_error( $page ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the owner must know the page is missing.
			error_log( 'Blazing Sun GDPR: privacy request page not created: ' . $page->get_error_message() );
			return 0;
		}
		// Pages without a language are not routed: give it the site's default one, as the auth pages get.
		$default = function_exists( 'bs_get_language_manager' ) ? bs_get_language_manager()->get_default() : null;
		update_post_meta( (int) $page, 'bs_language', is_array( $default ) && ! empty( $default['iso2'] ) ? (string) $default['iso2'] : 'en' );
		update_option( self::REQUEST_PAGE_OPTION, (int) $page );

		return (int) $page;
	}

	/** Drops the tables created here (not the consent log). */
	public static function drop(): void {
		global $wpdb;
		foreach ( array_keys( self::definitions() ) as $key ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- table name from $wpdb->prefix; schema change.
			$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table( $key ) );
		}
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * @return array<string,string> Table key => column and index definitions.
	 */
	private static function definitions(): array {
		return array(
			'requests'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			type varchar(20) NOT NULL,
			status varchar(20) NOT NULL,
			user_id bigint(20) unsigned NULL DEFAULT NULL,
			email varchar(190) NOT NULL DEFAULT '',
			name varchar(190) NOT NULL DEFAULT '',
			details text NULL,
			verify_token_hash char(64) NULL DEFAULT NULL,
			verified_at datetime NULL DEFAULT NULL,
			received_at datetime NULL DEFAULT NULL,
			due_at datetime NULL DEFAULT NULL,
			extended_until datetime NULL DEFAULT NULL,
			extension_reason text NULL,
			completed_at datetime NULL DEFAULT NULL,
			response text NULL,
			handled_by bigint(20) unsigned NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY status (status),
			KEY user_id (user_id),
			KEY email (email),
			KEY verify_token_hash (verify_token_hash)",
			'request_events' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_id bigint(20) unsigned NOT NULL,
			actor varchar(40) NOT NULL,
			event varchar(40) NOT NULL,
			note text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY request_id (request_id)',
			'processing'     => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			purpose text NULL,
			legal_basis varchar(30) NOT NULL,
			legitimate_interest text NULL,
			data_subjects text NULL,
			data_categories text NULL,
			special_categories tinyint(1) NOT NULL DEFAULT 0,
			special_categories_note text NULL,
			recipients text NULL,
			third_country_transfers text NULL,
			safeguards text NULL,
			retention text NULL,
			security_measures text NULL,
			role varchar(20) NOT NULL DEFAULT 'controller',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id)",
			'breaches'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			title varchar(190) NOT NULL,
			detected_at datetime NOT NULL,
			occurred_at datetime NULL DEFAULT NULL,
			description text NULL,
			data_categories text NULL,
			subjects_count int unsigned NULL DEFAULT NULL,
			records_count int unsigned NULL DEFAULT NULL,
			consequences text NULL,
			measures text NULL,
			risk varchar(10) NOT NULL DEFAULT 'low',
			authority_deadline datetime NOT NULL,
			authority_notified_at datetime NULL DEFAULT NULL,
			authority_reference varchar(190) NOT NULL DEFAULT '',
			delay_reason text NULL,
			subjects_notified_at datetime NULL DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY status (status)",
			'policies'       => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			document varchar(20) NOT NULL,
			version int unsigned NOT NULL,
			title varchar(190) NOT NULL DEFAULT '',
			summary_of_changes text NULL,
			url varchar(255) NOT NULL DEFAULT '',
			published_at datetime NOT NULL,
			requires_reconsent tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY document_version (document,version)",
			'acceptances'    => "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			document varchar(20) NOT NULL,
			version int unsigned NOT NULL,
			accepted_at datetime NOT NULL,
			ip varchar(45) NULL DEFAULT NULL,
			user_agent varchar(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY user_document (user_id,document)",
		);
	}
}
