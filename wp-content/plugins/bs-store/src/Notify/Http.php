<?php
/**
 * The one place a channel talks to the network: wp_remote_request(), no SDK.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Notify;

/**
 * Invokable, so tests hand channels a closure instead.
 */
final class Http {

	/** Seconds a provider may take. */
	private const TIMEOUT = 15;

	/**
	 * Sends a request.
	 *
	 * @param array{url:string,method:string,headers:array<string,string>,body:string} $request Request.
	 * @return array{status:int,body:string,error:string} status 0 and error when there was no response.
	 */
	public function __invoke( array $request ): array {
		$response = wp_remote_request(
			$request['url'],
			array(
				'method'      => $request['method'],
				'headers'     => $request['headers'],
				'body'        => 'GET' === $request['method'] ? null : $request['body'],
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'status' => 0,
				'body'   => '',
				'error'  => $response->get_error_message(),
			);
		}

		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
			'error'  => '',
		);
	}
}
