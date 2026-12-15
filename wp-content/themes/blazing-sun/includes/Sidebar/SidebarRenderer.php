<?php
/**
 * Sidebar renderer.
 *
 * Thin singleton wrapper around the SidebarHelpers trait. All sidebar
 * logic lives in the trait so it can be reused by any class in the
 * Sidebar namespace; this class exists only to provide a single shared
 * cache of parsed blocks / mode resolution per request.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Sidebar;

class SidebarRenderer {

	use SidebarHelpers;

	/** @var self|null Singleton instance. */
	private static ?self $instance = null;

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {}

	/**
	 * Return the singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		assert( self::$instance instanceof self, 'Instance must be SidebarRenderer' );

		return self::$instance;
	}
}
