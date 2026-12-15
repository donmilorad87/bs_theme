<?php
/**
 * Minimal S3 client (PUT / HEAD / DELETE object) with AWS Signature V4.
 *
 * Works with Amazon S3 and every S3-compatible store (Cloudflare R2,
 * DigitalOcean Spaces, Backblaze B2, Wasabi, MinIO). Written here instead of
 * pulling in the AWS SDK: the theme needs three calls, not three hundred.
 *
 * Signing reference:
 * https://docs.aws.amazon.com/AmazonS3/latest/API/sig-v4-header-based-auth.html
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Cdn;

final class S3Client implements ObjectStorage {

	/** shortcut: the whole file is read into memory to upload it; bigger files are skipped. Switch to multipart upload if large videos must be offloaded. */
	public const MAX_FILE_BYTES = 104857600;

	private const EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

	private const TIMEOUT_SECONDS = 30;

	private string $last_error = '';

	/**
	 * @param string $endpoint     Scheme + host, e.g. https://s3.eu-central-1.amazonaws.com.
	 * @param bool   $virtual_host True = bucket in the host name (Amazon S3), false = bucket in the path.
	 */
	public function __construct(
		private readonly string $endpoint,
		private readonly string $region,
		private readonly string $bucket,
		private readonly string $access_key,
		private readonly string $secret_key,
		private readonly bool $virtual_host = false,
	) {}

	public function put( string $key, string $in_file_path, string $mime ): bool {
		$size = is_readable( $in_file_path ) ? (int) filesize( $in_file_path ) : -1;
		if ( $size < 0 || $size > self::MAX_FILE_BYTES ) {
			$this->last_error = $size < 0 ? 'File is not readable: ' . $in_file_path : 'File is larger than 100 MB: ' . $in_file_path;
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload being sent to the bucket.
		$body = (string) file_get_contents( $in_file_path );
		return 200 === $this->request( 'PUT', $key, $body, array( 'content-type' => $mime ) )['code'];
	}

	public function head( string $key ): ?array {
		$response = $this->request( 'HEAD', $key );
		if ( 200 !== $response['code'] ) {
			return null;
		}
		return array(
			'size' => (int) ( $response['headers']['content-length'] ?? 0 ),
			'etag' => trim( (string) ( $response['headers']['etag'] ?? '' ), '"' ),
		);
	}

	public function delete( string $key ): bool {
		return in_array( $this->request( 'DELETE', $key )['code'], array( 200, 204 ), true );
	}

	public function last_error(): string {
		return $this->last_error;
	}

	/**
	 * Build the Authorization header value. Pure, so it can be checked
	 * against the test vectors AWS publishes.
	 *
	 * @param array<string, string> $headers Lower-case header name => value; every one is signed.
	 */
	public function authorization( string $method, string $path, array $headers, string $payload_hash, string $amz_date ): string {
		ksort( $headers );
		$canonical_headers = '';
		foreach ( $headers as $name => $value ) {
			$canonical_headers .= $name . ':' . trim( $value ) . "\n";
		}
		$signed_headers = implode( ';', array_keys( $headers ) );
		$canonical      = implode( "\n", array( $method, $path, '', $canonical_headers, $signed_headers, $payload_hash ) );

		$date    = substr( $amz_date, 0, 8 );
		$scope   = $date . '/' . $this->region . '/s3/aws4_request';
		$to_sign = implode( "\n", array( 'AWS4-HMAC-SHA256', $amz_date, $scope, hash( 'sha256', $canonical ) ) );

		$key = hash_hmac( 'sha256', $date, 'AWS4' . $this->secret_key, true );
		$key = hash_hmac( 'sha256', $this->region, $key, true );
		$key = hash_hmac( 'sha256', 's3', $key, true );
		$key = hash_hmac( 'sha256', 'aws4_request', $key, true );

		return 'AWS4-HMAC-SHA256 Credential=' . $this->access_key . '/' . $scope
			. ', SignedHeaders=' . $signed_headers
			. ', Signature=' . hash_hmac( 'sha256', $to_sign, $key );
	}

	/**
	 * @param array<string, string> $extra_headers Lower-case names.
	 * @return array{code: int, headers: array<string, string>}
	 */
	private function request( string $method, string $key, string $body = '', array $extra_headers = array() ): array {
		$scheme = (string) wp_parse_url( $this->endpoint, PHP_URL_SCHEME );
		$host   = (string) wp_parse_url( $this->endpoint, PHP_URL_HOST );
		$port   = wp_parse_url( $this->endpoint, PHP_URL_PORT );
		$host  .= is_int( $port ) ? ':' . $port : '';
		$path   = '/' . implode( '/', array_map( 'rawurlencode', explode( '/', ltrim( $key, '/' ) ) ) );
		if ( $this->virtual_host ) {
			$host = $this->bucket . '.' . $host;
		} else {
			$path = '/' . rawurlencode( $this->bucket ) . $path;
		}

		$payload_hash             = '' === $body ? self::EMPTY_SHA256 : hash( 'sha256', $body );
		$amz_date                 = gmdate( 'Ymd\THis\Z' );
		$headers                  = $extra_headers + array(
			'host'                 => $host,
			'x-amz-content-sha256' => $payload_hash,
			'x-amz-date'           => $amz_date,
		);
		$headers['authorization'] = $this->authorization( $method, $path, $headers, $payload_hash, $amz_date );
		unset( $headers['host'] );

		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_request_wp_remote_request -- storage endpoint configured by an administrator; needs a 30 s timeout for uploads.
		$response = wp_remote_request(
			$scheme . '://' . $host . $path,
			array(
				'method'  => $method,
				'headers' => $headers,
				'body'    => '' === $body ? null : $body,
				'timeout' => self::TIMEOUT_SECONDS, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- uploads of multi-megabyte images.
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->last_error = $response->get_error_message();
			return array(
				'code'    => 0,
				'headers' => array(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 300 && 404 !== $code ) {
			$this->last_error = $method . ' ' . $key . ': HTTP ' . $code . ' ' . $this->error_code( (string) wp_remote_retrieve_body( $response ) );
		}
		$out = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$out[ strtolower( (string) $name ) ] = is_array( $value ) ? (string) end( $value ) : (string) $value;
		}
		return array(
			'code'    => $code,
			'headers' => $out,
		);
	}

	/**
	 * S3 answers errors as XML: <Error><Code>AccessDenied</Code>…
	 */
	private function error_code( string $body ): string {
		return 1 === preg_match( '#<Code>([A-Za-z0-9]+)</Code>#', $body, $m ) ? $m[1] : '';
	}
}
