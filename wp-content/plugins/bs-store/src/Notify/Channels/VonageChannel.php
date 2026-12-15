<?php
/**
 * SMS through the Vonage (Nexmo) SMS API.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify\Channels;

use BlazingSun\Store\Notify\HttpChannel;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;
use BlazingSun\Store\Notify\SmsText;

/**
 * POST https://rest.nexmo.com/sms/json (form), Basic auth with API key + secret; from, to (digits), text,
 * type=unicode when the text is not GSM-7. Answer: messages[].status "0" = accepted, else error (1 = throttled).
 */
final class VonageChannel extends HttpChannel {

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'vonage';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return 'Vonage SMS';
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
			'api_key'    => array(
				'label'    => __( 'API key', 'bs-store' ),
				'type'     => 'text',
				'required' => true,
			),
			'api_secret' => array(
				'label'    => __( 'API secret', 'bs-store' ),
				'type'     => 'secret',
				'required' => true,
			),
			'from'       => array(
				'label'    => __( 'Sender', 'bs-store' ),
				'type'     => 'text',
				'required' => true,
				'help'     => __( 'Your Vonage number or a sender name (up to 11 letters, where the country allows it).', 'bs-store' ),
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
		$body = array(
			'from' => $this->setting( 'from' ),
			'to'   => ltrim( $recipient->phone, '+' ),
			'text' => $message->sms,
			'type' => 'GSM-7' === SmsText::analyse( $message->sms )['encoding'] ? 'text' : 'unicode',
		);

		return array(
			array(
				'url'     => 'https://rest.nexmo.com/sms/json',
				'method'  => 'POST',
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $this->setting( 'api_key' ) . ':' . $this->setting( 'api_secret' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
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
		$first = self::json( $body )['messages'][0] ?? null;
		if ( $status < 200 || $status >= 300 || ! is_array( $first ) ) {
			return self::http_failure( $status, '' );
		}
		$code = (string) ( $first['status'] ?? '' );
		if ( '0' === $code ) {
			return Result::sent( (string) ( $first['message-id'] ?? '' ) );
		}

		return Result::failed( trim( 'status ' . $code . ' ' . (string) ( $first['error-text'] ?? '' ) ), '1' === $code );
	}
}
