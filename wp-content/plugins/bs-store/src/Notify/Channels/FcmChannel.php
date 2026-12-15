<?php
/**
 * Firebase Cloud Messaging HTTP v1, for the store's mobile app (and web apps that use Firebase): the service-account
 * key signs a JWT (RS256, openssl), Google trades it for an access token, which is kept until it expires.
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
use Closure;

/**
 * POST https://fcm.googleapis.com/v1/projects/{project_id}/messages:send with Bearer token; {"message":{"token",…}};
 * 200 {"name"}; 404 UNREGISTERED / 403 SENDER_ID_MISMATCH = the device token is dead.
 */
final class FcmChannel extends HttpChannel {

	private const SCOPE     = 'https://www.googleapis.com/auth/firebase.messaging';
	private const TOKEN_URI = 'https://oauth2.googleapis.com/token';
	private const CACHE     = 'bs_store_notify_fcm_token';

	/**
	 * Token cache: fn( string $name, ?array $value = null ): ?array (reads, or writes and reads back).
	 *
	 * @var Closure
	 */
	private Closure $store;

	/**
	 * Access token of this request.
	 *
	 * @var string
	 */
	private string $token = '';

	/**
	 * Constructor.
	 *
	 * @param array<string,string> $settings Settings.
	 * @param callable|null        $http     Transport.
	 * @param Closure|null         $store    Token cache; null for a WordPress option.
	 */
	public function __construct( array $settings = array(), ?callable $http = null, ?Closure $store = null ) {
		parent::__construct( $settings, $http );
		$this->store = $store ?? static function ( string $name, ?array $value = null ): ?array {
			if ( null !== $value ) {
				update_option( $name, $value, false );
			}
			$saved = get_option( $name, null );

			return is_array( $saved ) ? $saved : null;
		};
	}

	/**
	 * Channel id.
	 */
	public function id(): string {
		return 'fcm';
	}

	/**
	 * Name.
	 */
	public function label(): string {
		return 'Firebase Cloud Messaging';
	}

	/**
	 * Kind.
	 */
	public function kind(): string {
		return self::KIND_PUSH;
	}

	/**
	 * Settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function fields(): array {
		return array(
			'service_account' => array(
				'label'    => __( 'Service account key (JSON)', 'bs-store' ),
				'type'     => 'secret',
				'rows'     => 6,
				'required' => true,
				'help'     => __( 'Firebase console → Project settings → Service accounts → Generate new private key; paste the whole file.', 'bs-store' ),
			),
		);
	}

	/**
	 * Configured when the key file has a project, an email and a private key.
	 */
	public function is_configured(): bool {
		$account = $this->account();

		return '' !== $account['project_id'] && '' !== $account['client_email'] && '' !== $account['private_key'];
	}

	/**
	 * Gets an access token, then sends.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 */
	public function send( Message $message, Recipient $recipient ): Result {
		if ( ! $this->is_configured() ) {
			return Result::skipped( 'not_configured' );
		}
		if ( array() === $recipient->push_of( 'fcm' ) ) {
			return Result::skipped( 'no_address' );
		}
		$this->token = $this->access_token( time() );
		if ( '' === $this->token ) {
			return Result::failed( 'no access token from Google (see the PHP error log)', true );
		}

		return parent::send( $message, $recipient );
	}

	/**
	 * Signed JWT for the token request (RS256).
	 *
	 * @param int $now Unix time.
	 * @return string '' when the key cannot sign.
	 */
	public function assertion( int $now ): string {
		$account   = $this->account();
		$input     = Token::b64(
			(string) wp_json_encode(
				array(
					'alg' => 'RS256',
					'typ' => 'JWT',
				)
			)
		) . '.' . Token::b64(
			(string) wp_json_encode(
				array(
					'iss'   => $account['client_email'],
					'scope' => self::SCOPE,
					'aud'   => $account['token_uri'],
					'iat'   => $now,
					'exp'   => $now + 3600,
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$key       = openssl_pkey_get_private( $account['private_key'] );
		$signature = '';
		if ( false === $key || ! openssl_sign( $input, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}

		return $input . '.' . Token::b64( $signature );
	}

	/**
	 * One request per FCM device token.
	 *
	 * @param Message   $message   Message.
	 * @param Recipient $recipient Recipient.
	 * @return array<int,array{url:string,method:string,headers:array<string,string>,body:string,subscription:int}>
	 */
	public function requests( Message $message, Recipient $recipient ): array {
		$url      = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode( $this->account()['project_id'] ) . '/messages:send';
		$requests = array();
		foreach ( $recipient->push_of( 'fcm' ) as $sub ) {
			$body = array(
				'token'        => (string) ( $sub['endpoint'] ?? '' ),
				'notification' => array(
					'title' => $message->push_title,
					'body'  => $message->push_body,
				),
				'data'         => array(
					'url'      => $message->push_url,
					'template' => $message->template,
				),
			);
			if ( str_starts_with( $message->push_url, 'https://' ) ) {
				$body['webpush'] = array( 'fcm_options' => array( 'link' => $message->push_url ) );
			}
			$requests[] = array(
				'url'          => $url,
				'method'       => 'POST',
				'headers'      => array(
					'Authorization' => 'Bearer ' . $this->token,
					'Content-Type'  => 'application/json',
				),
				'body'         => (string) wp_json_encode( array( 'message' => $body ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
				'subscription' => (int) ( $sub['id'] ?? 0 ),
			);
		}

		return $requests;
	}

	/**
	 * Reads FCM's answer.
	 *
	 * @param int                 $status  HTTP status.
	 * @param string              $body    Body.
	 * @param array<string,mixed> $request Request.
	 */
	public function parse( int $status, string $body, array $request ): Result {
		$data = self::json( $body );
		if ( 200 === $status && isset( $data['name'] ) ) {
			return Result::sent( (string) $data['name'] );
		}
		$code = '';
		foreach ( (array) ( $data['error']['details'] ?? array() ) as $detail ) {
			$code = is_array( $detail ) && isset( $detail['errorCode'] ) ? (string) $detail['errorCode'] : $code;
		}
		$reason = trim( $code . ' ' . (string) ( $data['error']['message'] ?? $data['error']['status'] ?? '' ) );
		if ( in_array( $code, array( 'UNREGISTERED', 'SENDER_ID_MISMATCH' ), true ) ) {
			return Result::failed( $reason, false, array( (int) ( $request['subscription'] ?? 0 ) ) );
		}
		if ( 401 === $status ) {
			( $this->store )( self::CACHE, array() );

			return Result::failed( $reason, true );
		}

		return self::http_failure( $status, $reason );
	}

	/**
	 * Cached access token, or a new one.
	 *
	 * @param int $now Unix time.
	 */
	private function access_token( int $now ): string {
		$owner  = md5( $this->account()['client_email'] );
		$cached = ( $this->store )( self::CACHE );
		if ( is_array( $cached ) && ( $cached['owner'] ?? '' ) === $owner && (int) ( $cached['expires'] ?? 0 ) > $now + 60 ) {
			return (string) $cached['token'];
		}
		$jwt      = $this->assertion( $now );
		$response = '' === $jwt ? null : ( $this->http )(
			array(
				'url'     => $this->account()['token_uri'],
				'method'  => 'POST',
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => http_build_query(
					array(
						'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
						'assertion'  => $jwt,
					)
				),
			)
		);
		$data     = null === $response ? array() : self::json( $response['body'] );
		if ( empty( $data['access_token'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a refused key must leave a trace (no secret in it).
			error_log( '[bs-store] FCM access token refused: ' . ( null === $response ? 'the service account key cannot sign' : 'HTTP ' . $response['status'] . ' ' . (string) ( $data['error_description'] ?? $data['error'] ?? $response['error'] ) ) );
			return '';
		}
		( $this->store )(
			self::CACHE,
			array(
				'owner'   => $owner,
				'token'   => (string) $data['access_token'],
				'expires' => $now + (int) ( $data['expires_in'] ?? 3600 ),
			)
		);

		return (string) $data['access_token'];
	}

	/**
	 * Parts of the service-account key file.
	 *
	 * @return array{project_id:string,client_email:string,private_key:string,token_uri:string}
	 */
	private function account(): array {
		$data = self::json( (string) ( $this->settings['service_account'] ?? '' ) );
		$uri  = (string) ( $data['token_uri'] ?? '' );

		return array(
			'project_id'   => (string) ( $data['project_id'] ?? '' ),
			'client_email' => (string) ( $data['client_email'] ?? '' ),
			'private_key'  => (string) ( $data['private_key'] ?? '' ),
			// Only Google's token address is trusted: the key file is pasted by hand.
			'token_uri'    => str_starts_with( $uri, 'https://oauth2.googleapis.com/' ) ? $uri : self::TOKEN_URI,
		);
	}
}
