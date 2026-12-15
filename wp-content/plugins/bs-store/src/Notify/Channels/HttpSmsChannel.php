<?php
/**
 * SMS through any provider with an HTTP API: the owner enters the address, method, headers, body template and how a
 * successful answer looks. For local providers that have no ready-made channel here.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify\Channels;

use BlazingSun\Store\Notify\HttpChannel;
use BlazingSun\Store\Notify\Message;
use BlazingSun\Store\Notify\Placeholders;
use BlazingSun\Store\Notify\Recipient;
use BlazingSun\Store\Notify\Result;

/**
 * Placeholders {to} (+381…), {to_digits} (381…), {text}, {sender}: URL-encoded in the address, and in the body escaped
 * for its content type (JSON string, form value, XML text, or as-is for plain text). GET puts the body in the query.
 */
final class HttpSmsChannel extends HttpChannel {

	/** Content types: setting value => Content-Type header and placeholder escaping. */
	private const TYPES = array(
		'json' => array( 'application/json', Placeholders::JSON ),
		'form' => array( 'application/x-www-form-urlencoded', Placeholders::FORM ),
		'xml'  => array( 'application/xml', Placeholders::XML ),
		'text' => array( 'text/plain; charset=UTF-8', Placeholders::TEXT ),
	);

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'http_sms';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return __( 'Other SMS gateway (HTTP)', 'bs-store' );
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
			'url'          => array(
				'label'    => __( 'Address', 'bs-store' ),
				'type'     => 'url',
				'required' => true,
				'help'     => __( 'The gateway\'s send address. May contain {to}, {to_digits}, {text} and {sender}.', 'bs-store' ),
			),
			'method'       => array(
				'label'   => __( 'Method', 'bs-store' ),
				'type'    => 'select',
				'options' => array(
					'POST' => 'POST',
					'GET'  => 'GET',
				),
			),
			'content_type' => array(
				'label'   => __( 'Body format', 'bs-store' ),
				'type'    => 'select',
				'options' => array(
					'json' => 'JSON',
					'form' => __( 'Form fields', 'bs-store' ),
					'xml'  => 'XML',
					'text' => __( 'Plain text', 'bs-store' ),
				),
			),
			'headers'      => array(
				'label' => __( 'Headers', 'bs-store' ),
				'type'  => 'secret',
				'rows'  => 3,
				'help'  => __( 'One per line, for example Authorization: Bearer abc123. Kept secret like a password.', 'bs-store' ),
			),
			'body'         => array(
				'label' => __( 'Body', 'bs-store' ),
				'type'  => 'textarea',
				'help'  => __( 'For example {"to":"{to}","text":"{text}"}. Values are escaped for the body format, so write the placeholders inside quotes for JSON.', 'bs-store' ),
			),
			'sender'       => array(
				'label' => __( 'Sender', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Filled into {sender}.', 'bs-store' ),
			),
			'success_text' => array(
				'label' => __( 'Success when the answer contains', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Empty: any answer with status 200–299 counts as sent.', 'bs-store' ),
			),
			'id_path'      => array(
				'label' => __( 'Message id in the answer', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'Path in a JSON answer, for example data.id or messages.0.id. Optional.', 'bs-store' ),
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
		$type   = self::TYPES[ $this->setting( 'content_type' ) ] ?? self::TYPES['json'];
		$values = array(
			'to'        => $recipient->phone,
			'to_digits' => ltrim( $recipient->phone, '+' ),
			'text'      => $message->sms,
			'sender'    => $this->setting( 'sender' ),
		);
		$url    = Placeholders::fill( $this->setting( 'url' ), $values, Placeholders::FORM );
		$method = 'GET' === $this->setting( 'method' ) ? 'GET' : 'POST';
		$body   = Placeholders::fill( (string) ( $this->settings['body'] ?? '' ), $values, 'GET' === $method ? Placeholders::FORM : $type[1] );
		if ( 'GET' === $method && '' !== $body ) {
			$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . $body;
			$body = '';
		}
		$headers = self::header_lines( (string) ( $this->settings['headers'] ?? '' ) );
		if ( 'POST' === $method ) {
			$headers += array( 'Content-Type' => $type[0] );
		}

		return array(
			array(
				'url'     => $url,
				'method'  => $method,
				'headers' => $headers,
				'body'    => $body,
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
		if ( $status < 200 || $status >= 300 ) {
			return self::http_failure( $status, wp_strip_all_tags( $body ) );
		}
		$expect = $this->setting( 'success_text' );
		if ( '' !== $expect && ! str_contains( $body, $expect ) ) {
			return Result::failed( 'answer without "' . $expect . '": ' . mb_substr( wp_strip_all_tags( $body ), 0, 200 ) );
		}

		return Result::sent( self::at_path( self::json( $body ), $this->setting( 'id_path' ) ) );
	}

	/**
	 * "Name: value" lines → headers; lines without a valid name are skipped.
	 *
	 * @param string $text Lines.
	 * @return array<string,string>
	 */
	private static function header_lines( string $text ): array {
		$headers = array();
		foreach ( preg_split( '/\R/', $text ) as $line ) {
			if ( 1 === preg_match( '/^([A-Za-z0-9-]+):\s*(.*)$/', trim( $line ), $m ) ) {
				$headers[ $m[1] ] = $m[2];
			}
		}

		return $headers;
	}

	/**
	 * Value at a dot path (data.id, messages.0.id), '' when missing.
	 *
	 * @param array<mixed> $data JSON.
	 * @param string       $path Path.
	 */
	private static function at_path( array $data, string $path ): string {
		if ( '' === $path ) {
			return '';
		}
		$value = $data;
		foreach ( array_slice( explode( '.', $path ), 0, 10 ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return '';
			}
			$value = $value[ $key ];
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
