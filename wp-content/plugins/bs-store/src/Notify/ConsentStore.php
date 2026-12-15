<?php
/**
 * Consent answers (bs_store_notification_consent): the newest answer per kind and contact counts.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use wpdb;

/**
 * Contacts are normalised: email lower case, phone E.164.
 */
final class ConsentStore {

	/** Where an answer came from. */
	public const SOURCES = array( 'checkout', 'account', 'link', 'browser', 'admin', 'api', 'capture' );

	/**
	 * Constructor.
	 *
	 * @param wpdb $db WordPress database object.
	 */
	public function __construct( private readonly wpdb $db ) {}

	/**
	 * Table name.
	 */
	public function table(): string {
		return $this->db->prefix . 'bs_store_notification_consent';
	}

	/**
	 * Newest answer, null when never asked.
	 *
	 * @param string $kind    email, sms or push.
	 * @param string $contact Email or E.164 phone.
	 */
	public function last( string $kind, string $contact ): ?bool {
		$contact = self::normalise( $contact );
		if ( '' === $contact ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table; must be fresh.
		$granted = $this->db->get_var( $this->db->prepare( 'SELECT granted FROM %i WHERE kind = %s AND contact IN (%s, %s) ORDER BY id_notification_consent DESC LIMIT 1', $this->table(), $kind, $contact, self::hashed( $contact ) ) );

		return null === $granted ? null : '1' === (string) $granted;
	}

	/**
	 * Records an answer (only when it differs from the newest one, so a page reload adds no row).
	 *
	 * @param string $kind        email, sms or push.
	 * @param string $contact     Email or E.164 phone.
	 * @param bool   $granted     Yes or no.
	 * @param string $source      One of SOURCES.
	 * @param int    $id_customer Customer, 0 for a visitor.
	 */
	public function record( string $kind, string $contact, bool $granted, string $source, int $id_customer = 0 ): bool {
		$contact = self::normalise( $contact );
		if ( '' === $contact || ! in_array( $source, self::SOURCES, true ) ) {
			return false;
		}
		if ( $this->last( $kind, $contact ) === $granted ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = $this->db->insert(
			$this->table(),
			array(
				'kind'        => $kind,
				'contact'     => $contact,
				'granted'     => $granted ? 1 : 0,
				'source'      => $source,
				'id_customer' => $id_customer,
				'date_add'    => current_time( 'mysql', true ),
			)
		);
		if ( false === $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost consent answer must leave a trace.
			error_log( '[bs-store] Saving a consent answer failed: ' . $this->db->last_error );
		}

		return false !== $done;
	}

	/**
	 * Answers of a contact or customer (privacy export).
	 *
	 * @param string[] $contacts    Emails / phones.
	 * @param int      $id_customer Customer.
	 * @return array<int,array<string,mixed>>
	 */
	public function history( array $contacts, int $id_customer ): array {
		$contacts = array_values( array_filter( array_map( array( self::class, 'normalise' ), $contacts ) ) );
		$in       = array() === $contacts ? "''" : implode( ',', array_fill( 0, count( $contacts ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- custom table; $in holds only placeholders.
		$rows = $this->db->get_results( $this->db->prepare( "SELECT * FROM %i WHERE id_customer = %d OR contact IN ({$in}) ORDER BY id_notification_consent ASC LIMIT 500", $this->table(), $id_customer, ...$contacts ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes the answers of a contact or customer (privacy erase). Unsubscribes are kept: erasing them would start
	 * sending again; the contact in them is replaced by a one-way hash.
	 *
	 * @param string[] $contacts    Emails / phones.
	 * @param int      $id_customer Customer.
	 */
	public function erase( array $contacts, int $id_customer ): int {
		$count = 0;
		foreach ( $this->history( $contacts, $id_customer ) as $row ) {
			$where = array( 'id_notification_consent' => (int) $row['id_notification_consent'] );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table.
			$done = '1' === (string) $row['granted']
				? $this->db->delete( $this->table(), $where )
				: $this->db->update(
					$this->table(),
					array(
						'contact'     => self::hashed( (string) $row['contact'] ),
						'id_customer' => 0,
					),
					$where
				);
			// phpcs:enable
			$count += false === $done ? 0 : 1;
		}

		return $count;
	}

	/**
	 * Lower-case email or trimmed phone.
	 *
	 * @param string $contact Contact.
	 */
	public static function normalise( string $contact ): string {
		$contact = trim( $contact );

		return mb_substr( str_contains( $contact, '@' ) ? strtolower( $contact ) : $contact, 0, 191 );
	}

	/**
	 * One-way form of an erased contact that still blocks sending: "sha256:<hex>".
	 *
	 * @param string $contact Contact.
	 */
	public static function hashed( string $contact ): string {
		return 'sha256:' . hash( 'sha256', self::normalise( $contact ) );
	}
}
