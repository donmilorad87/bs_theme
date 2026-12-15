<?php
/**
 * The automatic MaxMind GeoLite2 download: request and what to do with each answer.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * MaxMind's download permalinks (https://dev.maxmind.com/geoip/updating-databases): an HTTPS GET of
 * https://download.maxmind.com/geoip/databases/<edition>/download?suffix=tar.gz with HTTP basic authentication
 * (user name = account ID, password = licence key). The answer is a redirect to a presigned Cloudflare R2 address.
 * Redirects are followed by hand: WordPress would send the Authorization header to the storage host too, which must
 * not get the licence key (and a presigned request with a second authorization is refused).
 */
final class MaxMindDownload {

	public const URL = 'https://download.maxmind.com/geoip/databases/%s/download?suffix=tar.gz';

	/** Free editions with country data. */
	public const EDITIONS = array( 'GeoLite2-City', 'GeoLite2-Country' );

	/** Seconds allowed for one request (the City archive is ~40 MB). */
	public const TIMEOUT = 300;

	/**
	 * First request: URL and wp_remote_get() arguments (add 'filename'); null when a value is not valid.
	 *
	 * @param string $account Account ID (digits).
	 * @param string $key     Licence key.
	 * @param string $edition One of EDITIONS.
	 * @return array{url:string,args:array<string,mixed>}|null
	 */
	public static function request( string $account, string $key, string $edition ): ?array {
		if ( 1 !== preg_match( '/^\d{1,12}$/', $account ) || 1 !== preg_match( '/^[A-Za-z0-9_]{6,100}$/', $key ) || ! in_array( $edition, self::EDITIONS, true ) ) {
			return null;
		}

		return array(
			'url'  => sprintf( self::URL, $edition ),
			'args' => array(
				'headers'     => array(
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP basic authentication.
					'Authorization' => 'Basic ' . base64_encode( $account . ':' . $key ),
				),
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'stream'      => true,
			),
		);
	}

	/**
	 * Request for the address MaxMind redirected to (no credentials).
	 *
	 * @return array<string,mixed>
	 */
	public static function follow_args(): array {
		return array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 2,
			'stream'      => true,
		);
	}

	/**
	 * What an answer means: done (the file is downloaded), follow (download from the Location address),
	 * denied (wrong account ID or licence key), failed.
	 *
	 * @param int    $code     HTTP status.
	 * @param string $location Location header.
	 */
	public static function outcome( int $code, string $location ): string {
		if ( 200 === $code ) {
			return 'done';
		}
		if ( $code >= 300 && $code < 400 ) {
			return str_starts_with( $location, 'https://' ) ? 'follow' : 'failed';
		}

		return in_array( $code, array( 401, 403 ), true ) ? 'denied' : 'failed';
	}
}
