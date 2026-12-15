<?php
/**
 * Web Push (PWA) built in: VAPID (RFC 8292) and encrypted payloads (RFC 8291), sent straight to the browser's push
 * service (Google, Mozilla, Apple, Microsoft) with wp_remote_request; no third party in between.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify\Channels;

use BlazingSun\Store\Notify\HttpChannel;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;
use BlazingSun\Store\Notify\Token;
use BlazingSun\Store\Notify\WebPushCrypto;

/**
 * One request per browser subscription of the recipient. 404 / 410 from the push service = the subscription is gone.
 */
final class WebPushChannel extends HttpChannel {

	/** Seconds the push service keeps an undelivered message. */
	private const TTL = 86400;

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'webpush';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return __( 'Web Push (browser notifications)', 'bs-store' );
	}

	/**
	 * Kind.
	 */
	public function kind(): string {
		return self::KIND_PUSH;
	}

	/**
	 * Settings (the keys are generated with the "Generate keys" button).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function fields(): array {
		return array(
			'public_key'  => array(
				'label'    => __( 'Public key (VAPID)', 'bs-store' ),
				'type'     => 'readonly',
				'required' => true,
			),
			'private_key' => array(
				'label'    => __( 'Private key (VAPID)', 'bs-store' ),
				'type'     => 'readonly_secret',
				'required' => true,
				'help'     => __( 'Made on this server. New keys end every existing browser subscription.', 'bs-store' ),
			),
			'subject'     => array(
				'label' => __( 'Contact for push services', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'mailto: address or website the push services may contact, for example mailto:shop@example.com', 'bs-store' ),
			),
		);
	}

	/**
	 * One request per Web Push subscription.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 * @return array<int,array{url:string,method:string,headers:array<string,string>,body:string,subscription:int}>
	 */
	public function requests( Message $message, Recipient $recipient ): array {
		$payload  = (string) wp_json_encode(
			array(
				'title' => $message->push_title,
				'body'  => $message->push_body,
				'url'   => $message->push_url,
				'icon'  => $message->push_icon,
				'tag'   => $message->template,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		$public   = Token::unb64( $this->setting( 'public_key' ) );
		$subject  = '' === $this->setting( 'subject' ) ? 'mailto:' . (string) get_option( 'admin_email' ) : $this->setting( 'subject' );
		$requests = array();
		foreach ( $recipient->push_of( 'webpush' ) as $sub ) {
			$body  = WebPushCrypto::encrypt_for( $payload, Token::unb64( (string) ( $sub['p256dh'] ?? '' ) ), Token::unb64( (string) ( $sub['auth'] ?? '' ) ) );
			$vapid = WebPushCrypto::vapid_header( (string) ( $sub['endpoint'] ?? '' ), $subject, (string) ( $this->settings['private_key'] ?? '' ), $public, time() );
			if ( '' === $body || '' === $vapid ) {
				continue;
			}
			$requests[] = array(
				'url'          => (string) $sub['endpoint'],
				'method'       => 'POST',
				'headers'      => array(
					'Authorization'    => $vapid,
					'TTL'              => (string) self::TTL,
					'Urgency'          => 'normal',
					'Content-Type'     => 'application/octet-stream',
					'Content-Encoding' => 'aes128gcm',
				),
				'body'         => $body,
				'subscription' => (int) ( $sub['id'] ?? 0 ),
			);
		}

		return $requests;
	}

	/**
	 * Reads the push service's answer.
	 *
	 * @param int                 $status  HTTP status.
	 * @param string              $body    Body.
	 * @param array<string,mixed> $request Request.
	 */
	public function parse( int $status, string $body, array $request ): Result {
		if ( $status >= 200 && $status < 300 ) {
			return Result::sent();
		}
		if ( 404 === $status || 410 === $status ) {
			return Result::failed( 'subscription gone (HTTP ' . $status . ')', false, array( (int) ( $request['subscription'] ?? 0 ) ) );
		}

		return self::http_failure( $status, mb_substr( wp_strip_all_tags( $body ), 0, 200 ) );
	}
}
