<?php
/**
 * Sends a message through the enabled channels: in the order of the kinds asked for (push → SMS → email), the next
 * one only when the one before could not deliver; respects consent; logs every attempt; retries later what failed
 * for a passing reason (network, 429, 5xx).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use Closure;

/**
 * No hooks, no globals: the database parts arrive as closures (NotificationFactory builds them for WordPress).
 */
final class NotificationService {

	/** Retry delays in seconds after attempt 1, 2 and 3; after the third retry the send is given up. */
	private const BACKOFF = array(
		1 => 300,
		2 => 1800,
		3 => 7200,
	);

	/**
	 * Constructor.
	 *
	 * @param ChannelInterface[] $channels Enabled channels, in the owner's order.
	 * @param Closure            $consent  fn( string $kind, Recipient $recipient ): bool.
	 * @param Closure            $log      fn( array $row ): int — writes a log row (updates when it has an id), returns its id.
	 * @param Closure            $gone     fn( int[] $subscription_ids ): void — deactivates dead push subscriptions.
	 */
	public function __construct(
		private readonly array $channels,
		private readonly Closure $consent,
		private readonly Closure $log,
		private readonly Closure $gone
	) {}

	/**
	 * Channels of the service.
	 *
	 * @return ChannelInterface[]
	 */
	public function channels(): array {
		return $this->channels;
	}

	/**
	 * Sends through the first kind that delivers.
	 *
	 * @param Message                      $message   Message.
	 * @param Recipient                    $recipient Recipient.
	 * @param string[]                     $kinds     Kinds in order of preference (push, sms, email, connector).
	 * @param array{type?:string,id?:int} $about     Object the message is about, for the log.
	 */
	public function send( Message $message, Recipient $recipient, array $kinds, array $about = array() ): Result {
		$attempts = array();
		$sent     = null;
		foreach ( $kinds as $kind ) {
			foreach ( $this->of_kind( (string) $kind ) as $channel ) {
				$result     = $this->attempt( $channel, $message, $recipient );
				$attempts[] = array( $channel, $result );
				if ( $result->ok() ) {
					$sent = $result;
					break 2;
				}
			}
		}
		foreach ( $attempts as list( $channel, $result ) ) {
			$this->write( $channel, $result, $message, $recipient, $about, null === $sent );
		}
		if ( null !== $sent ) {
			return $sent;
		}

		return array() === $attempts ? Result::skipped( 'no_channel' ) : end( $attempts )[1];
	}

	/**
	 * Sends through every enabled channel of one kind (connectors: Bloomreach and a webhook both get the event).
	 *
	 * @param Message                     $message   Message.
	 * @param Recipient                   $recipient Recipient.
	 * @param string                      $kind      Kind.
	 * @param array{type?:string,id?:int} $about     Object, for the log.
	 * @return array<string,Result> By channel id.
	 */
	public function send_all( Message $message, Recipient $recipient, string $kind, array $about = array() ): array {
		$results = array();
		foreach ( $this->of_kind( $kind ) as $channel ) {
			$result                    = $this->attempt( $channel, $message, $recipient );
			$results[ $channel->id() ] = $result;
			$this->write( $channel, $result, $message, $recipient, $about, true );
		}

		return $results;
	}

	/**
	 * Sends a logged message again through its channel (cron retries and the log's "Send again").
	 *
	 * @param array<string,mixed> $row Log row: id, channel, attempts, payload {message, recipient}.
	 */
	public function retry( array $row ): Result {
		$channel  = $this->channel( (string) ( $row['channel'] ?? '' ) );
		$payload  = is_array( $row['payload'] ?? null ) ? $row['payload'] : array();
		$attempts = (int) ( $row['attempts'] ?? 0 ) + 1;
		if ( null === $channel || ! is_array( $payload['message'] ?? null ) || ! is_array( $payload['recipient'] ?? null ) ) {
			$result = Result::failed( 'channel switched off or message no longer kept' );
			( $this->log )( self::finished( (int) ( $row['id'] ?? 0 ), $result, $attempts ) );

			return $result;
		}
		$result = $this->attempt( $channel, Message::from_array( $payload['message'] ), Recipient::from_array( $payload['recipient'] ) )->from( $channel->id() );
		$next   = $result->retry ? self::next_retry( $attempts, time() ) : null;
		$keep   = null !== $next || Result::FAILED === $result->status;
		( $this->log )(
			( $keep ? array( 'payload' => $payload ) : array() ) + ( null === $next ? array() : array(
				'status'   => 'retrying',
				'retry_at' => $next,
			) ) + self::finished(
				(int) ( $row['id'] ?? 0 ),
				$result,
				$attempts
			)
		);

		return $result;
	}

	/**
	 * When to try again after a number of attempts, null to give up.
	 *
	 * @param int $attempts Attempts so far.
	 * @param int $now      Unix time.
	 */
	public static function next_retry( int $attempts, int $now ): ?int {
		return isset( self::BACKOFF[ $attempts ] ) ? $now + self::BACKOFF[ $attempts ] : null;
	}

	/**
	 * Enabled channel by id.
	 *
	 * @param string $id Channel id.
	 */
	public function channel( string $id ): ?ChannelInterface {
		foreach ( $this->channels as $channel ) {
			if ( $channel->id() === $id ) {
				return $channel;
			}
		}

		return null;
	}

	/**
	 * Enabled channels of a kind.
	 *
	 * @param string $kind Kind.
	 * @return ChannelInterface[]
	 */
	private function of_kind( string $kind ): array {
		return array_values( array_filter( $this->channels, static fn( ChannelInterface $c ): bool => $c->kind() === $kind ) );
	}

	/**
	 * One channel, with consent and dead subscriptions handled.
	 *
	 * @param ChannelInterface $channel   Channel.
	 * @param Message          $message   Message.
	 * @param Recipient        $recipient Recipient.
	 */
	private function attempt( ChannelInterface $channel, Message $message, Recipient $recipient ): Result {
		if ( ! ( $this->consent )( $channel->kind(), $recipient ) ) {
			return Result::skipped( 'consent' )->from( $channel->id() );
		}
		$result = $channel->send( $message, $recipient )->from( $channel->id() );
		if ( array() !== $result->gone ) {
			( $this->gone )( $result->gone );
		}

		return $result;
	}

	/**
	 * Writes the log row of an attempt.
	 *
	 * @param ChannelInterface            $channel   Channel.
	 * @param Result                      $result    Outcome.
	 * @param Message                     $message   Message.
	 * @param Recipient                   $recipient Recipient.
	 * @param array{type?:string,id?:int} $about     Object.
	 * @param bool                        $may_retry Whether a passing failure is retried (false once another channel delivered).
	 */
	private function write( ChannelInterface $channel, Result $result, Message $message, Recipient $recipient, array $about, bool $may_retry ): void {
		$retry = $may_retry && Result::FAILED === $result->status && $result->retry ? self::next_retry( 1, time() ) : null;
		( $this->log )(
			array(
				'channel'     => $channel->id(),
				'kind'        => $channel->kind(),
				'status'      => null === $retry ? $result->status : 'retrying',
				'provider_id' => $result->provider_id,
				'error'       => $result->error,
				'recipient'   => $recipient->masked( $channel->kind() ),
				'id_customer' => $recipient->id_customer,
				'template'    => $message->template,
				'object_type' => (string) ( $about['type'] ?? '' ),
				'object_id'   => (int) ( $about['id'] ?? 0 ),
				'attempts'    => 1,
				'retry_at'    => $retry,
				// Kept while a retry is due and on a failure (the log's "Send again"); dropped once sent or skipped.
				'payload'     => Result::FAILED !== $result->status ? null : array(
					'message'   => $message->to_array(),
					'recipient' => $recipient->to_array(),
				),
			)
		);
	}

	/**
	 * Update of a retried row.
	 *
	 * @param int    $id       Row id.
	 * @param Result $result   Outcome.
	 * @param int    $attempts Attempts now.
	 * @return array<string,mixed>
	 */
	private static function finished( int $id, Result $result, int $attempts ): array {
		return array(
			'id'          => $id,
			'status'      => $result->status,
			'provider_id' => $result->provider_id,
			'error'       => $result->error,
			'attempts'    => $attempts,
			'retry_at'    => null,
			'payload'     => null,
		);
	}
}
