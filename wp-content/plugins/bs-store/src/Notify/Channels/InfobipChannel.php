<?php
/**
 * SMS through Infobip (common in Serbia and the Balkans): the v3 "send SMS messages" API.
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
 * POST {base}/sms/3/messages, Authorization: App {key}; {"messages":[{"sender","destinations":[{"to"}],"content":{"text"}}]};
 * 200 with messages[].messageId and status.groupName (REJECTED = refused). Errors come as requestError.serviceException
 * or as errorCode / description; both are read.
 */
final class InfobipChannel extends HttpChannel {

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'infobip';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return 'Infobip SMS';
	}

	/**
	 * Kind.
	 */
	public function kind(): string {
		return self::KIND_SMS;
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function fields(): array {
		return array(
			'base_url' => array(
				'label'    => __( 'API base URL', 'bs-store' ),
				'type'     => 'url',
				'required' => true,
				'help'     => __( 'Your personal address from the Infobip portal, for example https://xxxxx.api.infobip.com', 'bs-store' ),
			),
			'api_key'  => array(
				'label'    => __( 'API key', 'bs-store' ),
				'type'     => 'secret',
				'required' => true,
			),
			'sender'   => array(
				'label' => __( 'Sender', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Sender name or number registered with Infobip. Empty uses your account default.', 'bs-store' ),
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
		if ( '' === $recipient->phone || '' === $message->sms ) {
			return array();
		}
		$sms = array(
			'destinations' => array( array( 'to' => ltrim( $recipient->phone, '+' ) ) ),
			'content'      => array( 'text' => $message->sms ),
		);
		if ( '' !== $this->setting( 'sender' ) ) {
			$sms = array( 'sender' => $this->setting( 'sender' ) ) + $sms;
		}

		return array(
			array(
				'url'     => rtrim( $this->setting( 'base_url' ), '/' ) . '/sms/3/messages',
				'method'  => 'POST',
				'headers' => array(
					'Authorization' => 'App ' . $this->setting( 'api_key' ),
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => (string) wp_json_encode( array( 'messages' => array( $sms ) ) ),
			),
		);
	}

	/**
	 * Reads the answer.
	 *
	 * @param int                 $status  HTTP status.
	 * @param string              $body    Body.
	 * @param array<string,mixed> $request Request.
	 */
	public function parse( int $status, string $body, array $request ): Result {
		$data  = self::json( $body );
		$first = $data['messages'][0] ?? null;
		if ( $status >= 200 && $status < 300 && is_array( $first ) ) {
			$group = (string) ( $first['status']['groupName'] ?? '' );
			if ( in_array( $group, array( 'REJECTED', 'UNDELIVERABLE' ), true ) ) {
				return Result::failed( trim( (string) ( $first['status']['name'] ?? $group ) . ' ' . (string) ( $first['status']['description'] ?? '' ) ) );
			}

			return Result::sent( (string) ( $first['messageId'] ?? '' ) );
		}
		$reason = (string) ( $data['requestError']['serviceException']['text'] ?? $data['description'] ?? '' );

		return self::http_failure( $status, $reason );
	}
}
