<?php
/**
 * SMS through Twilio Programmable Messaging (REST, form-encoded, HTTP Basic with Account SID + Auth Token).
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
 * POST https://api.twilio.com/2010-04-01/Accounts/{AccountSid}/Messages.json: To, From or MessagingServiceSid, Body;
 * 201 with "sid"; errors {"code","message"}.
 */
final class TwilioChannel extends HttpChannel {

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'twilio';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return 'Twilio SMS';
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
			'account_sid' => array(
				'label'    => __( 'Account SID', 'bs-store' ),
				'type'     => 'text',
				'required' => true,
				'help'     => __( 'Starts with AC; on the Twilio console home page.', 'bs-store' ),
			),
			'auth_token'  => array(
				'label'    => __( 'Auth token', 'bs-store' ),
				'type'     => 'secret',
				'required' => true,
			),
			'from'        => array(
				'label'    => __( 'Sender', 'bs-store' ),
				'type'     => 'text',
				'required' => true,
				'help'     => __( 'Your Twilio phone number (+…), an approved sender name, or a Messaging Service SID (starts with MG).', 'bs-store' ),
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
		$from  = $this->setting( 'from' );
		$body  = array(
			'To'   => $recipient->phone,
			'Body' => $message->sms,
		);
		$body += 1 === preg_match( '/^MG[0-9a-f]{32}$/i', $from ) ? array( 'MessagingServiceSid' => $from ) : array( 'From' => $from );

		return array(
			array(
				'url'     => 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $this->setting( 'account_sid' ) ) . '/Messages.json',
				'method'  => 'POST',
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $this->setting( 'account_sid' ) . ':' . $this->setting( 'auth_token' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'    => http_build_query( $body, '', '&', PHP_QUERY_RFC3986 ),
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
		$data = self::json( $body );
		if ( $status >= 200 && $status < 300 && isset( $data['sid'] ) ) {
			return Result::sent( (string) $data['sid'] );
		}

		return self::http_failure( $status, trim( ( isset( $data['code'] ) ? $data['code'] . ' ' : '' ) . (string) ( $data['message'] ?? '' ) ) );
	}
}
