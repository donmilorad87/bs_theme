<?php
/**
 * HookRegistry — central WordPress hook binder.
 *
 * @package BlazingSun\Hooks
 */

declare(strict_types=1);

namespace BlazingSun\Hooks;

use InvalidArgumentException;

/**
 * Resolves a list of HookSubscriber service IDs from the container, then
 * walks each one's `get_subscribed_hooks()` map and registers every binding
 * with `add_action`/`add_filter`. Subscribers are the ONLY mechanism by which
 * theme code wires into WordPress hooks — domain classes never touch the WP
 * hook API directly.
 */
final class HookRegistry {

	/**
	 * Maximum hook bindings allowed across all subscribers (NASA bound).
	 */
	private const MAX_BINDINGS = 5000;

	/**
	 * @param iterable<HookSubscriberInterface> $subscribers
	 */
	public function __construct( private readonly iterable $subscribers ) {}

	/**
	 * Register every subscriber's hook bindings with WordPress.
	 *
	 * @return int Total bindings registered.
	 */
	public function register_all(): int {
		assert( function_exists( 'add_action' ), 'WordPress must be loaded' );

		$count = 0;
		foreach ( $this->subscribers as $subscriber ) {
			if ( ! $subscriber instanceof HookSubscriberInterface ) {
				continue;
			}
			$count += $this->register_subscriber( $subscriber );
			if ( $count >= self::MAX_BINDINGS ) {
				break;
			}
		}
		return $count;
	}

	/**
	 * Register a single subscriber's hook bindings.
	 */
	private function register_subscriber( HookSubscriberInterface $subscriber ): int {
		$bindings = $subscriber->get_subscribed_hooks();
		assert( is_array( $bindings ), 'Subscriber must return array' );

		$count = 0;
		foreach ( $bindings as $hook_name => $definition ) {
			if ( ! is_string( $hook_name ) || '' === $hook_name ) {
				throw new InvalidArgumentException( 'Hook name must be a non-empty string' );
			}
			$normalised = $this->normalise( $definition );
			foreach ( $normalised as $entry ) {
				$method   = $entry[0];
				$priority = $entry[1] ?? 10;
				$args     = $entry[2] ?? 1;
				assert( method_exists( $subscriber, $method ), 'Subscriber method must exist: ' . $method );
				add_filter( $hook_name, array( $subscriber, $method ), $priority, $args );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Normalise a hook definition into a list of [method, priority, args] tuples.
	 *
	 * @param string|array{0:string,1?:int,2?:int}|array<int, array{0:string,1?:int,2?:int}> $definition
	 * @return array<int, array{0:string,1?:int,2?:int}>
	 */
	private function normalise( string|array $definition ): array {
		if ( is_string( $definition ) ) {
			return array( array( $definition ) );
		}
		if ( isset( $definition[0] ) && is_string( $definition[0] ) ) {
			/* Single tuple form: ['method', priority, args]. */
			return array( $definition );
		}
		/* List of tuples form. */
		$out = array();
		foreach ( $definition as $entry ) {
			if ( is_string( $entry ) ) {
				$out[] = array( $entry );
				continue;
			}
			if ( is_array( $entry ) && isset( $entry[0] ) && is_string( $entry[0] ) ) {
				$out[] = $entry;
			}
		}
		return $out;
	}
}
