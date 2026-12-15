<?php
/**
 * Counts attempts per visitor (e.g. per IP address) and refuses them above a limit within a time window.
 *
 * @package BlazingSun\Store
 */

declare(strict_types=1);

namespace BlazingSun\Store\Service;

/**
 * The counters live in one option (transients are not kept on every host). The theme's GlobalThrottle only watches
 * the theme's own REST routes and stores in transients, so the store keeps this small counter of its own.
 * shortcut: read-then-write, so two parallel attempts can count as one; fine for slowing down guessing.
 */
final class Throttle {

	public const OPTION = 'bs_store_throttle';

	/** Most counters kept; the oldest go first. */
	public const MAX_KEYS = 2000;

	/**
	 * Constructor.
	 *
	 * @param string $scope  What is counted, e.g. "tracking".
	 * @param int    $limit  Attempts allowed per window.
	 * @param int    $window Window length in seconds, from the first attempt.
	 */
	public function __construct(
		private readonly string $scope,
		private readonly int $limit,
		private readonly int $window
	) {}

	/**
	 * Records an attempt; false when the visitor is over the limit (the attempt is then not counted).
	 *
	 * @param string $who Visitor, e.g. the IP address.
	 */
	public function hit( string $who ): bool {
		$state                   = get_option( self::OPTION, array() );
		list( $allowed, $state ) = self::count( is_array( $state ) ? $state : array(), $this->scope . ':' . md5( $who ), time(), $this->limit, $this->window );
		update_option( self::OPTION, $state, false );

		return $allowed;
	}

	/**
	 * Counts one attempt in a set of counters.
	 *
	 * @param array<string,mixed> $state  Key => array( count, end of window ).
	 * @param string              $key    Counter.
	 * @param int                 $now    Now (Unix time).
	 * @param int                 $limit  Attempts allowed per window.
	 * @param int                 $window Window length in seconds.
	 * @return array{0:bool,1:array<string,array{0:int,1:int}>} Whether the attempt is allowed, the new counters.
	 */
	public static function count( array $state, string $key, int $now, int $limit, int $window ): array {
		$state = array_filter( $state, static fn( $entry ): bool => is_array( $entry ) && isset( $entry[0], $entry[1] ) && (int) $entry[1] > $now );
		$entry = $state[ $key ] ?? array( 0, $now + $window );
		if ( (int) $entry[0] >= $limit ) {
			return array( false, $state );
		}
		unset( $state[ $key ] );
		$state[ $key ] = array( (int) $entry[0] + 1, (int) $entry[1] );

		return array( true, array_slice( $state, -self::MAX_KEYS, null, true ) );
	}
}
