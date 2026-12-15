<?php

namespace BlazingSun\Traits;

/**
 * Static boot pattern for classes that register WordPress hooks.
 *
 * Classes using this trait must implement `register_hooks()`.
 */
trait Bootable {

	/** @var bool Whether boot() has been called. */
	private static bool $booted = false;

	/**
	 * Boot this service (call once during theme init).
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;
		static::register_hooks();
	}

	/**
	 * Register WordPress hooks for this service.
	 */
	abstract protected static function register_hooks(): void;
}
