<?php
/**
 * Sidebar facade.
 *
 * Static-call entry point used by theme templates. The actual logic
 * lives in SidebarTemplateTags (which delegates to SidebarRenderer +
 * SidebarHelpers). This class exists so templates can write
 * `Sidebar::render( 'left' )` instead of fishing the singleton out
 * by hand.
 *
 * @package BlazingSun
 */

namespace BlazingSun\Sidebar;

final class Sidebar {

	use SidebarTemplateTags;

	/** Disable instantiation — this class is purely a static facade. */
	private function __construct() {}
}
