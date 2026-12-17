<?php
/**
 * RequestService — data-subject requests (Art. 12, 15–22): guest requests
 * with email verification, requests from signed-in users, and the admin
 * workflow (start, note, extend, complete, reject) with an audit trail.
 *
 * Deadlines: due one month after receipt (30 days); one extension of up
 * to 60 days, never past 90 days after receipt (Art. 12(3)).
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

class RequestService {

	public const TYPES      = array( 'access', 'portability', 'rectification', 'erasure', 'restriction', 'objection', 'other' );
	public const USER_TYPES = array( 'rectification', 'restriction', 'objection', 'other' );
	public const STATUSES   = array( 'unverified', 'received', 'in_progress', 'extended', 'completed', 'rejected' );
	public const OPEN       = array( 'received', 'in_progress', 'extended' );
	public const CLOSED     = array( 'completed', 'rejected' );

	public const DUE_DAYS        = 30;
	public const MAX_EXTEND_DAYS = 60;
	public const LIMIT_DAYS      = 90;
	public const TOKEN_HOURS     = 48;
	private const MAX_TEXT       = 5000;

	public function __construct(
		private readonly RequestStore $store,
		private readonly GdprMailer $mailer,
	) {}

	public function store(): RequestStore {
		return $this->store;
	}

	private static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	private static function at( string $mysql ): int {
		return (int) strtotime( $mysql . ' UTC' );
	}

	/** When the answer is due for a request received at this time. */
	public static function due_at( string $received_at ): string {
		return gmdate( 'Y-m-d H:i:s', self::at( $received_at ) + self::DUE_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * The date the answer is due now: the extended date when there is one.
	 *
	 * @param array<string,mixed> $request Request row.
	 */
	public static function deadline( array $request ): ?string {
		$date = $request['extended_until'] ?? null;
		$date = null !== $date && '' !== $date ? $date : ( $request['due_at'] ?? null );

		return null !== $date && '' !== $date ? (string) $date : null;
	}

	/**
	 * @param array<string,mixed> $request Request row.
	 */
	public static function is_overdue( array $request, int $now ): bool {
		$deadline = self::deadline( $request );

		return in_array( $request['status'], self::OPEN, true ) && null !== $deadline && self::at( $deadline ) < $now;
	}

	/**
	 * A guest request: saved unverified; the email address must be confirmed
	 * through the emailed link before anyone works on it.
	 *
	 * @return array<string,mixed>|null The request, null when it could not be saved.
	 */
	public function create_guest( string $type, string $email, string $name, string $details, string $verify_url ): ?array {
		$token   = bin2hex( random_bytes( 32 ) );
		$request = $this->create(
			array(
				'type'              => $type,
				'status'            => 'unverified',
				'email'             => $email,
				'name'              => $name,
				'details'           => $details,
				'verify_token_hash' => hash( 'sha256', $token ),
			),
			'subject'
		);
		if ( null !== $request ) {
			$this->mailer->request_verification( $email, $type, add_query_arg( 'token', $token, $verify_url ) );
		}

		return $request;
	}

	/**
	 * Confirms a guest's email address: the request is received from now.
	 * Tokens work once and for 48 hours.
	 *
	 * @return array<string,mixed>|null The request, null for an unknown, used or expired token.
	 */
	public function verify( string $token ): ?array {
		if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
			return null;
		}
		$hash    = hash( 'sha256', $token );
		$request = $this->store->find_by_token_hash( $hash );
		if ( null === $request || 'unverified' !== $request['status'] || self::at( (string) $request['created_at'] ) + self::TOKEN_HOURS * HOUR_IN_SECONDS < time() ) {
			return null;
		}

		$now    = self::now();
		$fields = array(
			'status'            => 'received',
			'verify_token_hash' => null,
			'verified_at'       => $now,
			'received_at'       => $now,
			'due_at'            => self::due_at( $now ),
			'updated_at'        => $now,
		);
		// Of two concurrent clicks only the one that changed the row logs and sends the emails.
		if ( ! $this->store->claim_verification( (int) $request['id'], $hash, $fields ) ) {
			return null;
		}
		$request = array_merge( $request, $fields );
		$this->store->add_event( (int) $request['id'], 'subject', 'verified' );
		$this->mailer->request_received( $request );
		$this->mailer->request_admin( $request );

		return $request;
	}

	/**
	 * A request from a signed-in user: received straight away.
	 *
	 * @return array<string,mixed>|null
	 */
	public function create_for_user( int $user_id, string $email, string $name, string $type, string $details ): ?array {
		$now     = self::now();
		$request = $this->create(
			array(
				'type'        => $type,
				'status'      => 'received',
				'user_id'     => $user_id,
				'email'       => $email,
				'name'        => $name,
				'details'     => $details,
				'received_at' => $now,
				'due_at'      => self::due_at( $now ),
			),
			(string) $user_id
		);
		if ( null !== $request ) {
			$this->mailer->request_received( $request );
			$this->mailer->request_admin( $request );
		}

		return $request;
	}

	/**
	 * @param array<string,mixed> $fields Columns of the new request.
	 * @return array<string,mixed>|null
	 */
	private function create( array $fields, string $actor ): ?array {
		if ( ! in_array( $fields['type'], self::TYPES, true ) || ! is_email( $fields['email'] ) ) {
			return null;
		}
		$now     = self::now();
		$request = array_merge(
			$fields,
			array(
				'uuid'       => wp_generate_uuid4(),
				'details'    => substr( (string) $fields['details'], 0, self::MAX_TEXT ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$id      = $this->store->insert( $request );
		if ( 0 === $id ) {
			return null;
		}
		$this->store->add_event( $id, $actor, 'created' );

		return array( 'id' => $id ) + $request;
	}

	/**
	 * Admin action on an open request.
	 *
	 * @param string $action start | note | extend | complete | reject.
	 * @param string $text   Note, extension reason or response (required except for start).
	 * @param int    $days   Days to extend by (extend only).
	 * @return string '' on success, otherwise the reason it was refused.
	 */
	public function act( int $id, int $admin_id, string $action, string $text, int $days = 0 ): string {
		$request = $this->store->find( $id );
		$text    = substr( trim( $text ), 0, self::MAX_TEXT );
		if ( null === $request ) {
			return __( 'Request not found.', 'blazing-sun' );
		}
		if ( ! in_array( $request['status'], self::OPEN, true ) && 'note' !== $action ) {
			return __( 'This request is not open.', 'blazing-sun' );
		}
		if ( 'start' !== $action && '' === $text ) {
			return __( 'Please enter a text.', 'blazing-sun' );
		}

		$fields = match ( $action ) {
			'start'              => array( 'status' => 'in_progress' ),
			'note'               => array(),
			'extend'             => $this->extension( $request, $text, $days ),
			'complete', 'reject' => array(
				'status'       => 'complete' === $action ? 'completed' : 'rejected',
				'response'     => $text,
				'completed_at' => self::now(),
			),
			default              => null,
		};
		if ( null === $fields ) {
			return 'extend' === $action ? __( 'An extension can be given once, by 1 to 60 days, and must end within 90 days of receipt.', 'blazing-sun' ) : __( 'Unknown action.', 'blazing-sun' );
		}
		$fields += array(
			'handled_by' => $admin_id,
			'updated_at' => self::now(),
		);
		if ( ! $this->store->update( $id, $fields ) ) {
			return __( 'The request could not be saved.', 'blazing-sun' );
		}
		$this->store->add_event( $id, (string) $admin_id, $action, $text );

		$request = array_merge( $request, $fields );
		if ( 'extend' === $action ) {
			$this->mailer->request_extended( $request );
		} elseif ( in_array( $action, array( 'complete', 'reject' ), true ) ) {
			$this->mailer->request_closed( $request );
		}

		return '';
	}

	/**
	 * @param array<string,mixed> $request Request row.
	 * @return array<string,mixed>|null Null when the extension is not allowed.
	 */
	private function extension( array $request, string $reason, int $days ): ?array {
		if ( 'extended' === $request['status'] || $days < 1 || $days > self::MAX_EXTEND_DAYS || empty( $request['received_at'] ) ) {
			return null;
		}
		$until = self::at( (string) $request['due_at'] ) + $days * DAY_IN_SECONDS;
		if ( $until > self::at( (string) $request['received_at'] ) + self::LIMIT_DAYS * DAY_IN_SECONDS ) {
			return null;
		}

		return array(
			'status'           => 'extended',
			'extended_until'   => gmdate( 'Y-m-d H:i:s', $until ),
			'extension_reason' => $reason,
		);
	}

	/** Records that the admin ran the exporters or erasers for the request. */
	public function log( int $id, string $actor, string $event, string $note = '' ): void {
		$this->store->add_event( $id, $actor, $event, $note );
	}
}
