<?php
/**
 * Base of the channels that call a provider's HTTP API: build the request(s), send, read the answer.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

use Closure;

/**
 * requests() and parse() are pure, so every provider is tested with fixtures and no network.
 */
abstract class HttpChannel implements ChannelInterface {

	/**
	 * Transport: fn( array $request ): array{status:int,body:string,error:string}.
	 *
	 * @var Closure|Http
	 */
	protected $http;

	/**
	 * Constructor.
	 *
	 * @param array<string,string> $settings Field => value.
	 * @param callable|null        $http     Transport; null for the real one.
	 */
	public function __construct( protected readonly array $settings = array(), ?callable $http = null ) {
		$this->http = $http ?? new Http();
	}

	/**
	 * The HTTP requests for this message; empty when the recipient has no address for this channel.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 * @return array<int,array{url:string,method:string,headers:array<string,string>,body:string,subscription?:int}>
	 */
	abstract public function requests( Message $message, Recipient $recipient ): array;

	/**
	 * Reads the provider's answer.
	 *
	 * @param int                 $status  HTTP status.
	 * @param string              $body    Response body.
	 * @param array<string,mixed> $request The request it answers.
	 */
	abstract public function parse( int $status, string $body, array $request ): Result;

	/**
	 * Whether every required setting is filled in.
	 */
	public function is_configured(): bool {
		foreach ( $this->fields() as $name => $field ) {
			if ( ! empty( $field['required'] ) && '' === $this->setting( $name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Sends every request; sent when at least one went through (a customer with two devices).
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 */
	public function send( Message $message, Recipient $recipient ): Result {
		if ( ! $this->is_configured() ) {
			return Result::skipped( 'not_configured' );
		}
		$requests = $this->requests( $message, $recipient );
		if ( array() === $requests ) {
			return Result::skipped( 'no_address' );
		}
		$gone = array();
		$last = Result::failed( 'no_request' );
		$sent = null;
		foreach ( $requests as $request ) {
			$response = ( $this->http )( $request );
			$result   = '' !== $response['error'] ? Result::failed( $response['error'], true ) : $this->parse( $response['status'], $response['body'], $request );
			$gone     = array_merge( $gone, $result->gone );
			if ( $result->ok() ) {
				$sent = $sent ?? $result;
			} else {
				$last = $result;
			}
		}

		return null === $sent ? Result::failed( $last->error, $last->retry, $gone ) : Result::sent( $sent->provider_id, $gone );
	}

	/**
	 * A setting, trimmed.
	 *
	 * @param string $name Field.
	 */
	protected function setting( string $name ): string {
		return trim( (string) ( $this->settings[ $name ] ?? '' ) );
	}

	/**
	 * Decoded JSON body, array() when it is not JSON.
	 *
	 * @param string $body Body.
	 * @return array<mixed>
	 */
	protected static function json( string $body ): array {
		$data = json_decode( $body, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Failure of an HTTP status with a reason taken from the provider's answer.
	 *
	 * @param int    $status HTTP status.
	 * @param string $reason Provider's reason ('' for none).
	 */
	protected static function http_failure( int $status, string $reason ): Result {
		return Result::failed( trim( 'HTTP ' . $status . ' ' . mb_substr( $reason, 0, 300 ) ), Result::retryable( $status ) );
	}
}
