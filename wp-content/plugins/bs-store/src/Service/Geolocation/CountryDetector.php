<?php
/**
 * Finds a visitor's country: Cloudflare's CF-IPCountry header when the owner trusts it, else the IP database.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * The header is trusted only when the owner switches it on: anyone can send CF-IPCountry to a site that is also
 * reachable without Cloudflare. Cloudflare's "XX" (unknown) and "T1" (Tor) fall back to the database.
 */
final class CountryDetector {

	/**
	 * Constructor.
	 *
	 * @param MmdbReader|null $reader           IP database, null when none is installed.
	 * @param bool            $trust_cloudflare Whether the CF-IPCountry header is trusted.
	 */
	public function __construct(
		private readonly ?MmdbReader $reader,
		private readonly bool $trust_cloudflare
	) {}

	/**
	 * Whether a country source is available (without one, geolocation stays off).
	 */
	public function available(): bool {
		return $this->trust_cloudflare || null !== $this->reader;
	}

	/**
	 * Country of an address from the database, with the reason when there is none: found, loopback, private,
	 * reserved, invalid, no_database, not_found.
	 *
	 * @param string          $ip     Address.
	 * @param MmdbReader|null $reader Database, null when none is installed.
	 * @return array{country:?string,reason:string}
	 */
	public static function explain( string $ip, ?MmdbReader $reader ): array {
		$kind    = IpAddress::kind( $ip );
		$country = 'public' === $kind && null !== $reader ? $reader->country( $ip ) : null;
		$reason  = match ( true ) {
			'public' !== $kind  => $kind,
			null === $reader    => 'no_database',
			null === $country   => 'not_found',
			default             => 'found',
		};

		return array(
			'country' => $country,
			'reason'  => $reason,
		);
	}

	/**
	 * Country of a visitor and where it came from.
	 *
	 * @param string $ip     Visitor address.
	 * @param string $header CF-IPCountry header value, '' when absent.
	 * @return array{country:?string,source:string} source: cloudflare | database | none.
	 */
	public function detect( string $ip, string $header ): array {
		$header = strtoupper( trim( $header ) );
		if ( $this->trust_cloudflare && 1 === preg_match( '/^[A-Z]{2}$/', $header ) && ! in_array( $header, array( 'XX', 'T1' ), true ) ) {
			return array(
				'country' => $header,
				'source'  => 'cloudflare',
			);
		}
		if ( null !== $this->reader ) {
			return array(
				'country' => $this->reader->country( $ip ),
				'source'  => 'database',
			);
		}

		return array(
			'country' => null,
			'source'  => $this->trust_cloudflare ? 'cloudflare' : 'none',
		);
	}
}
