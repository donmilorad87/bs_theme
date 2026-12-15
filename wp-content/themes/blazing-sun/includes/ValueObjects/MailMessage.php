<?php
/**
 * MailMessage — single immutable mail payload for the Mailer contract.
 *
 * @package BlazingSun\ValueObjects
 */

declare(strict_types=1);

namespace BlazingSun\ValueObjects;

use InvalidArgumentException;

final class MailMessage {

	/**
	 * @param string                $to_email   Recipient email address.
	 * @param string                $subject    Subject line.
	 * @param string                $body_html  HTML body.
	 * @param array<int, string>    $attachments Absolute paths to attachments.
	 * @param string|null           $reply_to   Optional reply-to address.
	 */
	public function __construct(
		public readonly string $to_email,
		public readonly string $subject,
		public readonly string $body_html,
		public readonly array $attachments = array(),
		public readonly ?string $reply_to = null,
	) {
		if ( false === filter_var( $to_email, FILTER_VALIDATE_EMAIL ) ) {
			throw new InvalidArgumentException( 'Invalid recipient email: ' . esc_html( $to_email ) );
		}
		if ( '' === $subject ) {
			throw new InvalidArgumentException( 'Mail subject must not be empty' );
		}
		if ( '' === $body_html ) {
			throw new InvalidArgumentException( 'Mail body must not be empty' );
		}
		foreach ( $attachments as $attachment ) {
			if ( ! is_string( $attachment ) || '' === $attachment ) {
				throw new InvalidArgumentException( 'Attachments must be non-empty strings' );
			}
		}
		if ( null !== $reply_to && false === filter_var( $reply_to, FILTER_VALIDATE_EMAIL ) ) {
			throw new InvalidArgumentException( 'Invalid reply-to email: ' . esc_html( $reply_to ) );
		}
	}
}
