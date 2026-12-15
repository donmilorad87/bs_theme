<?php
/**
 * Email through wp_mail(), inside the store's email layout. Always available.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify\Channels;

use BlazingSun\Store\Notify\ChannelInterface;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;
use Closure;

/**
 * Adds List-Unsubscribe headers (RFC 2369 / RFC 8058 one-click) when the message carries an unsubscribe address.
 */
final class EmailChannel implements ChannelInterface {

	/**
	 * Mail function: fn( string $to, string $subject, string $html, string[] $headers ): bool.
	 *
	 * @var Closure
	 */
	private Closure $mailer;

	/**
	 * Constructor.
	 *
	 * @param Closure      $render fn( Message ): string — full HTML of the email.
	 * @param Closure|null $mailer Mail function; null for wp_mail().
	 */
	public function __construct( private readonly Closure $render, ?Closure $mailer = null ) {
		$this->mailer = $mailer ?? static fn( string $to, string $subject, string $html, array $headers ): bool => wp_mail( $to, $subject, $html, $headers );
	}

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'email';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return __( 'Email', 'bs-store' );
	}

	/**
	 * Kind.
	 */
	public function kind(): string {
		return self::KIND_EMAIL;
	}

	/**
	 * No settings: the shop name and email address of Preferences are used.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function fields(): array {
		return array();
	}

	/**
	 * Always ready.
	 */
	public function is_configured(): bool {
		return true;
	}

	/**
	 * Sends the email.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 */
	public function send( Message $message, Recipient $recipient ): Result {
		if ( ! is_email( $recipient->email ) ) {
			return Result::skipped( 'no_address' );
		}
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$cancel  = (string) ( $message->data['unsubscribe_url'] ?? '' );
		if ( '' !== $cancel ) {
			$headers[] = 'List-Unsubscribe: <' . $cancel . '>';
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		$sent = ( $this->mailer )( $recipient->email, $message->subject, ( $this->render )( $message ), $headers );

		return $sent ? Result::sent() : Result::failed( 'wp_mail returned false', true );
	}
}
