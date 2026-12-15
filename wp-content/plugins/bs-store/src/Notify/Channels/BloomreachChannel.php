<?php
/**
 * Connector: Bloomreach Engagement (Exponea) Tracking API. The store tracks the event on the customer; Bloomreach's
 * own scenarios then send the email, SMS or push.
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
 * POST {base}/track/v2/projects/{projectToken}/customers/events, Basic auth with API key id + secret;
 * {"customer_ids":{"registered":email},"event_type","timestamp","properties"}; 200 {"success":true}.
 */
final class BloomreachChannel extends HttpChannel {

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'bloomreach';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return 'Bloomreach Engagement';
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
			'base_url'      => array(
				'label' => __( 'API base URL', 'bs-store' ),
				'type'  => 'url',
				'help'  => __( 'Empty for https://api.exponea.com; your project settings show another one if your data lives elsewhere.', 'bs-store' ),
			),
			'project_token' => array(
				'label'    => __( 'Project token', 'bs-store' ),
				'type'     => 'text',
				'required' => true,
			),
			'api_key_id'    => array(
				'label'    => __( 'API key ID', 'bs-store' ),
				'type'     => 'text',
				'required' => true,
				'help'     => __( 'A private API key with the permission Events → Set.', 'bs-store' ),
			),
			'api_secret'    => array(
				'label'    => __( 'API secret', 'bs-store' ),
				'type'     => 'secret',
				'required' => true,
			),
			'id_key'        => array(
				'label' => __( 'Customer ID name', 'bs-store' ),
				'type'  => 'text',
				'help'  => __( 'The hard ID that holds the email address in your project. Empty for "registered".', 'bs-store' ),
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
		if ( '' === $message->event || '' === $recipient->email ) {
			return array();
		}
		$base = '' === $this->setting( 'base_url' ) ? 'https://api.exponea.com' : rtrim( $this->setting( 'base_url' ), '/' );
		$key  = '' === $this->setting( 'id_key' ) ? 'registered' : $this->setting( 'id_key' );

		return array(
			array(
				'url'     => $base . '/track/v2/projects/' . rawurlencode( $this->setting( 'project_token' ) ) . '/customers/events',
				'method'  => 'POST',
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $this->setting( 'api_key_id' ) . ':' . $this->setting( 'api_secret' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
					'Content-Type'  => 'application/json',
				),
				'body'    => (string) wp_json_encode(
					array(
						'customer_ids' => array( $key => strtolower( $recipient->email ) ),
						'event_type'   => $message->event,
						'timestamp'    => time(),
						'properties'   => $message->data,
					),
					JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				),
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
		if ( $status >= 200 && $status < 300 && true === ( $data['success'] ?? false ) ) {
			return Result::sent();
		}
		$errors = $data['errors'] ?? $data['error'] ?? '';

		return self::http_failure( $status, is_array( $errors ) ? implode( '; ', array_map( 'strval', array_filter( $errors, 'is_scalar' ) ) ) : (string) $errors );
	}
}
