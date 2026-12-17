<?php
/**
 * Policies — versioned privacy / terms / cookie documents and the record of
 * who accepted which version (registration and re-acceptance, spec §3.5, §8).
 *
 * Publishing a version with "requires re-consent" asks every visitor again
 * (cookie banner) and shows signed-in users a re-acceptance notice until
 * they accept the current privacy and terms versions.
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class Policies {

	/** Documents a user has to accept (registration and re-acceptance). */
	public const ACCEPTED  = array( 'terms', 'privacy' );
	private const MAX_ROWS = 500;

	/** @var array<string,int> Per-request cache of current versions. */
	private array $current = array();

	/**
	 * Latest published version of a document; 0 when none was published.
	 */
	public function current_version( string $document ): int {
		global $wpdb;
		if ( ! isset( $this->current[ $document ] ) ) {
			$table = GdprSchema::table( 'policies' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
			$this->current[ $document ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version) FROM {$table} WHERE document = %s", $document ) );
		}

		return $this->current[ $document ];
	}

	/**
	 * @return array<int,array<string,string>> Newest first.
	 */
	public function all(): array {
		global $wpdb;
		$table = GdprSchema::table( 'policies' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY document ASC, version DESC LIMIT %d", self::MAX_ROWS ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Publishes the next version of a document.
	 *
	 * @param array{document:string,title:string,summary:string,url:string,requires_reconsent:bool} $data Cleaned with clean().
	 * @return int The new version number, 0 on failure.
	 */
	public function publish( array $data ): int {
		global $wpdb;
		$version = $this->current_version( $data['document'] ) + 1;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
		$inserted = $wpdb->insert(
			GdprSchema::table( 'policies' ),
			array(
				'document'           => $data['document'],
				'version'            => $version,
				'title'              => $data['title'],
				'summary_of_changes' => $data['summary'],
				'url'                => $data['url'],
				'published_at'       => gmdate( 'Y-m-d H:i:s' ),
				'requires_reconsent' => $data['requires_reconsent'] ? 1 : 0,
			)
		);
		if ( false === $inserted ) {
			GdprSchema::log_write_failure( 'insert', GdprSchema::table( 'policies' ) );
			return 0;
		}
		$this->current[ $data['document'] ] = $version;
		if ( $data['requires_reconsent'] ) {
			GdprSettings::bump_version();
		}

		return $version;
	}

	/**
	 * Cleans the publish form.
	 *
	 * @param array<string,mixed> $raw Submitted fields.
	 * @return array{document:string,title:string,summary:string,url:string,requires_reconsent:bool}|null Null for an unknown document.
	 */
	public static function clean( array $raw ): ?array {
		$document = sanitize_key( (string) ( $raw['document'] ?? '' ) );
		if ( ! in_array( $document, GdprSettings::DOCUMENTS, true ) ) {
			return null;
		}
		$url = (string) ( $raw['url'] ?? '' );

		return array(
			'document'           => $document,
			'title'              => sanitize_text_field( (string) ( $raw['title'] ?? '' ) ),
			'summary'            => sanitize_textarea_field( (string) ( $raw['summary'] ?? '' ) ),
			'url'                => 1 === preg_match( '#^https?://#i', $url ) ? esc_url_raw( $url ) : '',
			'requires_reconsent' => ! empty( $raw['requires_reconsent'] ),
		);
	}

	/** Records that a user accepted a document version. */
	public function accept( int $user_id, string $document, int $version, string $ip, string $user_agent ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom theme table.
		$inserted = $wpdb->insert(
			GdprSchema::table( 'acceptances' ),
			array(
				'user_id'     => $user_id,
				'document'    => $document,
				'version'     => $version,
				'accepted_at' => gmdate( 'Y-m-d H:i:s' ),
				'ip'          => wp_privacy_anonymize_ip( $ip ),
				'user_agent'  => substr( $user_agent, 0, 255 ),
			)
		);
		if ( false === $inserted ) {
			GdprSchema::log_write_failure( 'insert', GdprSchema::table( 'acceptances' ) );
		}

		return false !== $inserted;
	}

	/** Records acceptance of the current terms and privacy versions. */
	public function accept_current( int $user_id, string $ip, string $user_agent ): bool {
		$ok = true;
		foreach ( self::ACCEPTED as $document ) {
			$ok = $this->accept( $user_id, $document, $this->current_version( $document ), $ip, $user_agent ) && $ok;
		}

		return $ok;
	}

	/**
	 * @return array<int,array<string,string>> Newest first.
	 */
	public function acceptances( int $user_id ): array {
		global $wpdb;
		$table = GdprSchema::table( 'acceptances' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d", $user_id, self::MAX_ROWS ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Documents whose current published version the user has not accepted.
	 * Nothing is missing while no version of a document was published.
	 *
	 * @return array<int,string>
	 */
	public function missing( int $user_id ): array {
		$accepted = array();
		foreach ( $this->acceptances( $user_id ) as $row ) {
			$accepted[ $row['document'] ] = max( (int) $row['version'], $accepted[ $row['document'] ] ?? 0 );
		}
		$missing = array();
		foreach ( self::ACCEPTED as $document ) {
			$current = $this->current_version( $document );
			if ( $current > 0 && ( $accepted[ $document ] ?? 0 ) < $current ) {
				$missing[] = $document;
			}
		}

		return $missing;
	}

	/** Erasure: acceptances are anonymised like consent proof. */
	public function anonymise_for_user( int $user_id ): int {
		global $wpdb;
		$table = GdprSchema::table( 'acceptances' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom theme table; name from $wpdb->prefix.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET user_id = 0, ip = NULL, user_agent = '' WHERE user_id = %d", $user_id ) );
	}
}
