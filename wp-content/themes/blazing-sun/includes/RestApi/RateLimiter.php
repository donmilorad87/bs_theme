<?php
/**
 * Rate Limiter Trait
 *
 * Provides shared rate-limiting methods for REST API endpoints.
 * Uses WordPress transients for storage.
 *
 * @package BlazingSun\RestApi
 */

namespace BlazingSun\RestApi;

trait RateLimiter {

	/**
	 * Get the client IP address.
	 *
	 * @return string IP address.
	 */
	private function get_client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '0.0.0.0';

		assert( is_string( $ip ), 'IP must be a string' );
		assert( strlen( $ip ) > 0, 'IP must not be empty' );

		return $ip;
	}

	/**
	 * Rate-limit key for a client IP: an IPv6 subscriber usually holds a
	 * whole /64, so the /64 counts as one client. IPv4 and IPv4-mapped
	 * addresses are returned unchanged.
	 *
	 * @param string $ip Client IP.
	 * @return string The IP, or "<prefix>::/64".
	 */
	private function ip_limit_key( string $ip ): string {
		$packed = false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? false : inet_pton( $ip );
		if ( false === $packed || str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return $ip;
		}
		assert( 16 === strlen( $packed ), 'An IPv6 address packs to 16 bytes' );
		$key = (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
		assert( '' !== $key, 'Key must not be empty' );

		return $key;
	}

	/**
	 * Read a counter. The value holds its own end time because transients
	 * live in the object cache when one is active, so the
	 * `_transient_timeout_` option cannot be relied on.
	 *
	 * @param string $key Full transient key.
	 * @return array{count:int,expires:int}
	 */
	private function read_rate_state( string $key ): array {
		$state = get_transient( $key );

		if ( is_array( $state ) && isset( $state['count'], $state['expires'] ) ) {
			return array(
				'count'   => (int) $state['count'],
				'expires' => (int) $state['expires'],
			);
		}

		/* Plain integer: counter written before the end time was stored. */
		return array(
			'count'   => (int) $state,
			'expires' => 0,
		);
	}

	/**
	 * Check if an IP is rate-limited.
	 *
	 * @param string $prefix       Transient prefix.
	 * @param string $ip           Client IP.
	 * @param int    $max_attempts Maximum allowed attempts.
	 * @return bool True if rate-limited.
	 */
	private function is_rate_limited_by_ip( $prefix, $ip, $max_attempts ) {
		return $this->is_rate_limited_by_key( $prefix, $ip, $max_attempts );
	}

	/**
	 * Check if a key (IP, email, username, etc.) is rate-limited.
	 *
	 * @param string $prefix       Transient prefix.
	 * @param string $key_value    The key to check.
	 * @param int    $max_attempts Maximum allowed attempts.
	 * @return bool True if rate-limited.
	 */
	private function is_rate_limited_by_key( $prefix, $key_value, $max_attempts ) {
		assert( is_string( $prefix ), 'Prefix must be a string' );
		assert( is_int( $max_attempts ) && $max_attempts > 0, 'Max attempts must be positive' );

		$state = $this->read_rate_state( $prefix . md5( (string) $key_value ) );

		return $state['count'] >= $max_attempts;
	}

	/**
	 * Increment the rate limit counter. The window starts at the first
	 * attempt and is not extended by later ones.
	 *
	 * shortcut: read-then-write, so parallel requests can lose an increment;
	 * move to wp_cache_incr() if a limit ever has to be exact.
	 *
	 * @param string $prefix     Transient prefix.
	 * @param string $identifier IP or key to track.
	 * @param int    $window_sec Time window in seconds.
	 */
	private function increment_rate_limit( $prefix, $identifier, $window_sec ) {
		assert( is_string( $prefix ), 'Prefix must be a string' );
		assert( is_int( $window_sec ) && $window_sec > 0, 'Window must be positive' );

		$key     = $prefix . md5( $identifier );
		$state   = $this->read_rate_state( $key );
		$now     = time();
		$expires = $state['expires'] > $now ? $state['expires'] : $now + $window_sec;

		set_transient(
			$key,
			array(
				'count'   => $state['count'] + 1,
				'expires' => $expires,
			),
			$expires - $now
		);
	}

	/**
	 * Get the remaining seconds until a rate limit expires.
	 *
	 * @param string $prefix     Transient prefix.
	 * @param string $identifier IP or key that is limited.
	 * @return int Remaining seconds (0 if not found or already expired).
	 */
	private function get_rate_limit_remaining( $prefix, $identifier ) {
		assert( is_string( $prefix ), 'Prefix must be a string' );
		assert( is_string( $identifier ), 'Identifier must be a string' );

		$state = $this->read_rate_state( $prefix . md5( $identifier ) );

		return max( 0, $state['expires'] - time() );
	}

	/**
	 * Format remaining seconds into a human-readable string.
	 *
	 * @param int $seconds Remaining seconds.
	 * @return string Formatted string (e.g. "4 minutes", "2 minutes and 30 seconds").
	 */
	private function format_wait_time( $seconds ) {
		assert( is_int( $seconds ) && $seconds >= 0, 'Seconds must be non-negative' );

		if ( $seconds <= 0 ) {
			return __( 'a few seconds', 'blazing-sun' );
		}

		$minutes = (int) floor( $seconds / 60 );
		$secs    = $seconds % 60;

		if ( $minutes > 0 && $secs > 0 ) {
			return sprintf(
				/* translators: 1: minutes, 2: seconds */
				__( '%1$d minute(s) and %2$d second(s)', 'blazing-sun' ),
				$minutes,
				$secs
			);
		}

		if ( $minutes > 0 ) {
			return sprintf(
				/* translators: %d: minutes */
				__( '%d minute(s)', 'blazing-sun' ),
				$minutes
			);
		}

		return sprintf(
			/* translators: %d: seconds */
			__( '%d second(s)', 'blazing-sun' ),
			$secs
		);
	}

	/**
	 * Get a per-client identifier for throttling.
	 *
	 * Logged-in users use their user ID. Guests use their IP address: a
	 * cookie or session token is chosen by the client, so a script that
	 * sends none would never be limited.
	 *
	 * @return string
	 */
	protected function get_rate_identifier(): string {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return 'user_' . get_current_user_id();
		}

		return 'ip_' . $this->get_client_ip();
	}

	/**
	 * Get global throttle limit (max submissions).
	 *
	 * @return int
	 */
	protected function get_global_throttle_limit(): int {
		$limit = get_option( 'bs_contact_throttle_limit', 5 );
		$limit = absint( $limit );
		if ( $limit < 1 ) {
			$limit = 5;
		}
		if ( $limit > 200 ) {
			$limit = 200;
		}
		return $limit;
	}

	/**
	 * Get global throttle window in seconds.
	 *
	 * @return int
	 */
	protected function get_global_throttle_window(): int {
		$minutes = get_option( 'bs_contact_throttle_window', 1 );
		$minutes = absint( $minutes );
		if ( $minutes < 1 ) {
			$minutes = 1;
		}
		if ( $minutes > 1440 ) {
			$minutes = 1440;
		}
		return $minutes * 60;
	}
}
