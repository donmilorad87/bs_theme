<?php
/**
 * Writes the store log (Advanced Parameters → Logs) and mails serious entries to the site admin.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

use BlazingSun\Store\Model\Log;
use wpdb;

/**
 * Every entry is stored; from the severity chosen in BS_LOGS_BY_EMAIL up it is also mailed (5 = never).
 */
final class Logger {

	/**
	 * Constructor.
	 *
	 * @param wpdb          $db     WordPress database object.
	 * @param Configuration $config Store settings.
	 */
	public function __construct(
		private readonly wpdb $db,
		private readonly Configuration $config
	) {}

	/**
	 * Adds an entry.
	 *
	 * @param string $message     What happened.
	 * @param int    $severity    Log::INFORMATIVE … Log::MAJOR; kept between 1 and 4.
	 * @param int    $error_code  Optional error number.
	 * @param string $object_type Optional class of the object concerned, e.g. Order.
	 * @param int    $object_id   Optional id of that object.
	 */
	public function add( string $message, int $severity = Log::INFORMATIVE, int $error_code = 0, string $object_type = '', int $object_id = 0 ): bool {
		$severity = max( Log::INFORMATIVE, min( Log::MAJOR, $severity ) );
		$entry    = new Log(
			array(
				'severity'    => $severity,
				'error_code'  => $error_code,
				'message'     => $message,
				'object_type' => mb_substr( $object_type, 0, 32 ),
				'object_id'   => $object_id,
				'id_employee' => get_current_user_id(),
			)
		);
		if ( $severity >= (int) $this->config->get( 'BS_LOGS_BY_EMAIL', '5' ) ) {
			$this->mail( $entry );
		}

		return $entry->save();
	}

	/**
	 * Deletes every entry.
	 */
	public function clear(): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$done = false !== $this->db->query( $this->db->prepare( 'DELETE FROM %i', Log::table() ) );
		if ( ! $done ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed write must leave a trace.
			error_log( '[bs-store] Deleting the log failed: ' . $this->db->last_error );
		}

		return $done;
	}

	/**
	 * Mails an entry to the site admin.
	 *
	 * @param Log $entry Entry.
	 */
	private function mail( Log $entry ): void {
		$severity = Log::severities()[ (int) $entry->get( 'severity' ) ];
		/* translators: 1: severity, e.g. Error. 2: the log message. */
		$subject = sprintf( __( 'Store log (%1$s): %2$s', 'bs-store' ), $severity, mb_substr( (string) $entry->get( 'message' ), 0, 80 ) );
		/* translators: 1: the log message. 2: severity. 3: error code. 4: object type and id, e.g. Order 12. */
		$body = sprintf( __( "%1\$s\n\nSeverity: %2\$s\nError code: %3\$d\nConcerns: %4\$s", 'bs-store' ), $entry->get( 'message' ), $severity, $entry->get( 'error_code' ), trim( $entry->get( 'object_type' ) . ' ' . ( $entry->get( 'object_id' ) ? $entry->get( 'object_id' ) : '' ) ) );
		if ( ! wp_mail( (string) get_option( 'admin_email' ), $subject, $body ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed mail must leave a trace; not logged to the store log, which would loop.
			error_log( '[bs-store] Mailing a store log entry failed.' );
		}
	}
}
