<?php
/**
 * Outcome of one send.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Value object.
 */
final class Result {

	public const SENT    = 'sent';
	public const FAILED  = 'failed';
	public const SKIPPED = 'skipped';

	/**
	 * Constructor.
	 *
	 * @param string $status      sent, failed or skipped (nothing to send to, no consent, channel off).
	 * @param string $provider_id Message id the provider gave back.
	 * @param string $error       Why it failed or was skipped (never a secret).
	 * @param bool   $retry       Whether trying again later may work (network error, 429, 5xx).
	 * @param int[]  $gone        Push subscriptions the push service reported as dead (to deactivate).
	 * @param string $channel     Channel that produced it (filled by the NotificationService).
	 */
	public function __construct(
		public readonly string $status,
		public readonly string $provider_id = '',
		public readonly string $error = '',
		public readonly bool $retry = false,
		public readonly array $gone = array(),
		public readonly string $channel = ''
	) {}

	/**
	 * Sent.
	 *
	 * @param string $provider_id Provider's message id.
	 * @param int[]  $gone        Dead subscriptions found on the way.
	 */
	public static function sent( string $provider_id = '', array $gone = array() ): self {
		return new self( self::SENT, $provider_id, '', false, $gone );
	}

	/**
	 * Failed.
	 *
	 * @param string $error Reason.
	 * @param bool   $retry Whether to try again later.
	 * @param int[]  $gone  Dead subscriptions.
	 */
	public static function failed( string $error, bool $retry = false, array $gone = array() ): self {
		return new self( self::FAILED, '', $error, $retry, $gone );
	}

	/**
	 * Not attempted.
	 *
	 * @param string $reason Reason.
	 */
	public static function skipped( string $reason ): self {
		return new self( self::SKIPPED, '', $reason );
	}

	/**
	 * Whether it was sent.
	 */
	public function ok(): bool {
		return self::SENT === $this->status;
	}

	/**
	 * Same result, marked with the channel.
	 *
	 * @param string $channel Channel id.
	 */
	public function from( string $channel ): self {
		return new self( $this->status, $this->provider_id, $this->error, $this->retry, $this->gone, $channel );
	}

	/**
	 * Retry decision of an HTTP status: network errors (0), 408, 429 and 5xx may work later.
	 *
	 * @param int $status HTTP status, 0 for no response.
	 */
	public static function retryable( int $status ): bool {
		return 0 === $status || 408 === $status || 429 === $status || $status >= 500;
	}
}
