<?php
/**
 * The public internet address of the network the shop runs on, asked from a "what is my IP" service, for
 * BS_GEOLOCATION_PRIVATE = public (a local copy or an office network shares its internet connection with the server,
 * so the server's public address is the visitor's).
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service\Geolocation;

/**
 * The address is kept with its time in the option OPTION (transients do not persist on every host) and asked again
 * after a day; a failed lookup is retried at most every ten minutes and the last good address stays in use meanwhile.
 * Only IPv4 is asked for: both services answer over IPv4, and an IPv6 address of the same connection is in the
 * same country.
 */
final class PublicAddress {

	public const OPTION = 'bs_store_geolocation_public_ip';

	/** Services in the order they are asked; both answer the caller's address as plain text, free, no key. */
	public const SERVICES = array( 'https://api.ipify.org', 'https://ifconfig.me/ip' );

	/** A found address is used for a day. */
	private const MAX_AGE = DAY_IN_SECONDS;

	/** A failed lookup is not repeated sooner than this. */
	private const RETRY = 600;

	/** Seconds to wait for each service. */
	private const TIMEOUT = 3;

	/**
	 * Stored state: ip (last address found), found (when), tried (last lookup).
	 *
	 * @var array{ip:string,found:int,tried:int}
	 */
	private array $state;

	/**
	 * Constructor.
	 *
	 * @param array<string,mixed> $state Stored state; anything not valid is ignored.
	 */
	public function __construct( array $state ) {
		$ip          = (string) ( $state['ip'] ?? '' );
		$this->state = array(
			'ip'    => 'public' === IpAddress::kind( $ip ) ? $ip : '',
			'found' => (int) ( $state['found'] ?? 0 ),
			'tried' => (int) ( $state['tried'] ?? 0 ),
		);
	}

	/**
	 * The public address, asked again when it is a day old (or $force); null when none was ever found.
	 *
	 * @param int  $now   Unix time.
	 * @param bool $force Ask now, whatever the age and the retry pause.
	 */
	public function address( int $now, bool $force = false ): ?string {
		$fresh  = '' !== $this->state['ip'] && $now - $this->state['found'] < self::MAX_AGE;
		$paused = $now - $this->state['tried'] < self::RETRY;
		if ( $force || ( ! $fresh && ! $paused ) ) {
			$this->state['tried'] = $now;
			$found                = self::lookup();
			if ( null !== $found ) {
				$this->state['ip']    = $found;
				$this->state['found'] = $now;
			}
		}

		return $this->cached();
	}

	/**
	 * The last address found, without asking; null when none.
	 */
	public function cached(): ?string {
		return '' === $this->state['ip'] ? null : $this->state['ip'];
	}

	/**
	 * State to store.
	 *
	 * @return array{ip:string,found:int,tried:int}
	 */
	public function state(): array {
		return $this->state;
	}

	/**
	 * Asks the services in order; the first public address answered wins. Failures go to the error log once per lookup.
	 */
	private static function lookup(): ?string {
		$errors = array();
		foreach ( self::SERVICES as $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => 256,
				)
			);
			if ( is_wp_error( $response ) ) {
				$errors[] = $url . ': ' . $response->get_error_message();
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$ip   = trim( wp_remote_retrieve_body( $response ) );
			if ( 200 === $code && 'public' === IpAddress::kind( $ip ) ) {
				return $ip;
			}
			$errors[] = $url . ': HTTP ' . $code . ', no public address in the answer';
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed lookup must leave a trace; at most one line per ten minutes.
		error_log( '[bs-store] Geolocation: the public address of this network could not be found (' . implode( '; ', $errors ) . ').' );

		return null;
	}

	/**
	 * WordPress: the public address from the stored option, saved again when a lookup ran.
	 *
	 * @param bool $force Ask now (the "Look up again" button).
	 */
	public static function current( bool $force = false ): ?string {
		$stored  = get_option( self::OPTION, array() );
		$address = new self( is_array( $stored ) ? $stored : array() );
		$ip      = $address->address( time(), $force );
		if ( $address->state() !== $stored ) {
			update_option( self::OPTION, $address->state(), false );
		}

		return $ip;
	}

	/**
	 * WordPress: the stored address and when it was found, without asking.
	 *
	 * @return array{ip:string,found:int,tried:int}
	 */
	public static function stored(): array {
		$stored = get_option( self::OPTION, array() );

		return ( new self( is_array( $stored ) ? $stored : array() ) )->state();
	}
}
