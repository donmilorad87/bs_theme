<?php
/**
 * Connector: POSTs every event as JSON to an address (Zapier, n8n, Make, your own system), signed with HMAC-SHA256.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify\Channels;

use BlazingSun\Store\Notify\HttpChannel;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;

/**
 * Headers: X-BS-Event, X-BS-Timestamp, X-BS-Signature: sha256=<hex HMAC of "<timestamp>.<body>"> with the shared secret.
 * The receiver recomputes the HMAC and refuses old timestamps (replays).
 */
final class WebhookChannel extends HttpChannel {

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'webhook';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return __( 'Webhook', 'bs-store' );
	}

	/**
	 * Kind.
	 */
	public function kind(): string {
		return self::KIND_CONNECTOR;
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function fields(): array {
		return array(
			'url'    => array(
				'label'    => __( 'Address', 'bs-store' ),
				'type'     => 'url',
				'required' => true,
				'help'     => __( 'Every event (for example cart_abandoned) is posted here as JSON.', 'bs-store' ),
			),
			'secret' => array(
				'label'    => __( 'Signing secret', 'bs-store' ),
				'type'     => 'secret',
				'required' => true,
				'help'     => __( 'Shared with the receiver; each request carries X-BS-Signature: sha256=HMAC of "timestamp.body".', 'bs-store' ),
			),
		);
	}

	/**
	 * The request.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 * @return array<int,array{url:string,method:string,headers:array<string,string>,body:string}>
	 */
	public function requests( Message $message, Recipient $recipient ): array {
		if ( '' === $message->event ) {
			return array();
		}
		$stamp = (string) time();
		$body  = (string) wp_json_encode(
			array(
				'event'     => $message->event,
				'timestamp' => (int) $stamp,
				'recipient' => array(
					'id_customer' => $recipient->id_customer,
					'email'       => $recipient->email,
					'phone'       => $recipient->phone,
					'locale'      => $recipient->locale,
					'name'        => $recipient->name,
				),
				'data'      => $message->data,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		return array(
			array(
				'url'     => $this->setting( 'url' ),
				'method'  => 'POST',
				'headers' => array(
					'Content-Type'   => 'application/json',
					'X-BS-Event'     => $message->event,
					'X-BS-Timestamp' => $stamp,
					'X-BS-Signature' => 'sha256=' . hash_hmac( 'sha256', $stamp . '.' . $body, $this->setting( 'secret' ) ),
				),
				'body'    => $body,
			),
		);
	}

	/**
	 * Any 2xx is delivered.
	 *
	 * @param int                 $status  HTTP status.
	 * @param string              $body    Body.
	 * @param array<string,mixed> $request Request.
	 */
	public function parse( int $status, string $body, array $request ): Result {
		return $status >= 200 && $status < 300 ? Result::sent() : self::http_failure( $status, mb_substr( wp_strip_all_tags( $body ), 0, 200 ) );
	}
}
