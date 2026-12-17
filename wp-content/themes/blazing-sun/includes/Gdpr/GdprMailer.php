<?php
/**
 * GdprMailer — the GDPR module's emails (spec §9). Each one can be
 * replaced by a template on the Email page (EmailTemplates::events()).
 *
 * @package BlazingSun\Gdpr
 */

declare(strict_types=1);

namespace BlazingSun\Gdpr;

use BlazingSun\Services\EmailTemplate;
use BlazingSun\Services\MailService;

class GdprMailer {

	/**
	 * Sends one email; tests replace this. Never throws: a failed email
	 * must not stop an erasure or the retention run that sends it.
	 */
	protected function send( string $to, string $event, string $subject, string $title, array $paragraphs, array $values ): bool {
		try {
			$sent = $this->deliver( $to, $event, $subject, $title, $paragraphs, $values );
		} catch ( \Throwable $error ) {
			$sent = false;
		}
		if ( ! $sent ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a lost GDPR email must leave a trace (no address, no mailer message: no personal data in logs).
			error_log( 'Blazing Sun GDPR: email not sent: ' . $event . ( isset( $error ) ? ' (' . get_class( $error ) . ')' : '' ) );
		}

		return $sent;
	}

	/**
	 * @param array<int,string>   $paragraphs Body paragraphs.
	 * @param array<string,mixed> $values     Template placeholders.
	 */
	protected function deliver( string $to, string $event, string $subject, string $title, array $paragraphs, array $values ): bool {
		$template = new EmailTemplate();

		return ( new MailService() )->send( $to, $template->subject( $event, $subject, $values ), $template->gdpr( $event, $title, $paragraphs, $values ) );
	}

	/**
	 * Who hears about new requests, overdue requests and breaches:
	 * the notification addresses, else the DPO, else the site admin.
	 *
	 * @return array<int,string>
	 */
	public static function team(): array {
		$settings = GdprSettings::get();
		$emails   = array_filter( explode( ',', (string) $settings['notify_emails'] ) );
		if ( array() === $emails ) {
			$emails = array( '' !== $settings['dpo_email'] ? $settings['dpo_email'] : (string) get_option( 'admin_email' ) );
		}

		return array_values( array_filter( $emails, 'is_email' ) );
	}

	/** Human-readable name of a request type. */
	public static function type_label( string $type ): string {
		$labels = array(
			'access'        => __( 'Access to my data', 'blazing-sun' ),
			'portability'   => __( 'Copy of my data (portability)', 'blazing-sun' ),
			'rectification' => __( 'Correction of my data', 'blazing-sun' ),
			'erasure'       => __( 'Deletion of my data', 'blazing-sun' ),
			'restriction'   => __( 'Restriction of processing', 'blazing-sun' ),
			'objection'     => __( 'Objection to processing', 'blazing-sun' ),
			'other'         => __( 'Other', 'blazing-sun' ),
		);

		return $labels[ $type ] ?? $type;
	}

	private static function date( ?string $mysql ): string {
		return null === $mysql || '' === $mysql ? '' : gmdate( 'Y-m-d', (int) strtotime( $mysql . ' UTC' ) );
	}

	public function request_verification( string $email, string $type, string $link ): bool {
		$values = array(
			'link' => $link,
			'type' => self::type_label( $type ),
		);
		/* translators: %s: request type */
		$intro = sprintf( __( 'We received a privacy request (%s) for this email address. Open this link within 48 hours to confirm it:', 'blazing-sun' ), $values['type'] );

		return $this->send( $email, 'gdpr_request_verify', __( 'Confirm your privacy request', 'blazing-sun' ), __( 'Confirm your privacy request', 'blazing-sun' ), array( $intro, $link, __( 'If you did not send this request, ignore this email.', 'blazing-sun' ) ), $values );
	}

	/**
	 * @param array<string,mixed> $request Request row.
	 */
	public function request_received( array $request ): bool {
		$values = array(
			'reference' => (string) $request['uuid'],
			'type'      => self::type_label( (string) $request['type'] ),
			'due_date'  => self::date( $request['due_at'] ?? null ),
		);
		/* translators: 1: request reference, 2: date */
		$line = sprintf( __( 'Reference: %1$s. We will answer by %2$s.', 'blazing-sun' ), $values['reference'], $values['due_date'] );

		return $this->send( (string) $request['email'], 'gdpr_request_received', __( 'Your privacy request was received', 'blazing-sun' ), __( 'Privacy request received', 'blazing-sun' ), array( $values['type'], $line ), $values );
	}

	/**
	 * @param array<string,mixed> $request Request row.
	 */
	public function request_admin( array $request ): void {
		$values = array(
			'reference' => (string) $request['uuid'],
			'type'      => self::type_label( (string) $request['type'] ),
			'email'     => (string) $request['email'],
			'due_date'  => self::date( $request['due_at'] ?? null ),
			'link'      => admin_url( 'admin.php?page=bs-gdpr&bs_view=requests&bs_request=' . (int) $request['id'] ),
		);
		/* translators: 1: request type, 2: email address, 3: date */
		$line = sprintf( __( '%1$s from %2$s. Answer by %3$s.', 'blazing-sun' ), $values['type'], $values['email'], $values['due_date'] );
		foreach ( self::team() as $to ) {
			$this->send( $to, 'gdpr_request_admin', __( 'New privacy request', 'blazing-sun' ), __( 'New privacy request', 'blazing-sun' ), array( $line, $values['link'] ), $values );
		}
	}

	/**
	 * @param array<string,mixed> $request Request row after the extension.
	 */
	public function request_extended( array $request ): bool {
		$values = array(
			'reference' => (string) $request['uuid'],
			'due_date'  => self::date( $request['extended_until'] ?? null ),
			'reason'    => (string) $request['extension_reason'],
		);
		/* translators: 1: request reference, 2: date */
		$line = sprintf( __( 'We need more time to answer your request %1$s. New date: %2$s.', 'blazing-sun' ), $values['reference'], $values['due_date'] );

		return $this->send( (string) $request['email'], 'gdpr_request_extended', __( 'Your privacy request: more time needed', 'blazing-sun' ), __( 'More time needed', 'blazing-sun' ), array( $line, $values['reason'] ), $values );
	}

	/**
	 * @param array<string,mixed> $request Completed or rejected request row.
	 */
	public function request_closed( array $request ): bool {
		$completed = 'completed' === $request['status'];
		$values    = array(
			'reference' => (string) $request['uuid'],
			'response'  => (string) $request['response'],
		);
		$event     = $completed ? 'gdpr_request_completed' : 'gdpr_request_rejected';
		$title     = $completed ? __( 'Privacy request completed', 'blazing-sun' ) : __( 'Privacy request refused', 'blazing-sun' );
		$lines     = array( $values['response'] );
		if ( ! $completed ) {
			$authority = GdprSettings::get();
			/* translators: 1: supervisory authority name, 2: its website */
			$lines[] = sprintf( __( 'You may lodge a complaint with a supervisory authority: %1$s %2$s', 'blazing-sun' ), $authority['authority_name'], $authority['authority_url'] );
		}

		return $this->send( (string) $request['email'], $event, $title, $title, $lines, $values );
	}

	/**
	 * @param array<int,string> $lines One line per overdue request or breach.
	 */
	public function overdue_digest( array $lines ): void {
		$values = array( 'summary' => implode( "\n", $lines ) );
		foreach ( self::team() as $to ) {
			$this->send( $to, 'gdpr_overdue_digest', __( 'GDPR deadlines need attention', 'blazing-sun' ), __( 'GDPR deadlines', 'blazing-sun' ), $lines, $values );
		}
	}

	public function account_deleted( string $email ): bool {
		return $this->send( $email, 'gdpr_account_deleted', __( 'Your account was deleted', 'blazing-sun' ), __( 'Account deleted', 'blazing-sun' ), array( __( 'Your account and the personal data linked to it have been deleted.', 'blazing-sun' ) ), array() );
	}

	public function inactive_warning( string $email, string $date ): bool {
		$values = array(
			'date'      => $date,
			'login_url' => wp_login_url(),
		);
		/* translators: %s: date */
		$line = sprintf( __( 'You have not signed in for a long time. Your account and its data will be deleted on %s. To keep it, sign in before then.', 'blazing-sun' ), $date );

		return $this->send( $email, 'gdpr_inactive_warning', __( 'Your account will be deleted', 'blazing-sun' ), __( 'Your account will be deleted', 'blazing-sun' ), array( $line, $values['login_url'] ), $values );
	}

	public function breach_notice( string $email, string $subject, string $message ): bool {
		return $this->send( $email, 'gdpr_breach_notice', $subject, $subject, array( $message ), array( 'message' => $message ) );
	}
}
