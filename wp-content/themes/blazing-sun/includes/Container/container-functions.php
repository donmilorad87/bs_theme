<?php
/**
 * Container access — single procedural entry point.
 *
 * Templates and legacy procedural code use `bs_container()` to resolve
 * services. New domain code should accept dependencies via constructor
 * injection instead.
 *
 * @package BlazingSun\Container
 */

declare(strict_types=1);

use BlazingSun\Container\ContainerFactory;
use BlazingSun\Hooks\HookRegistry;
use DI\Container;

if ( ! function_exists( 'bs_container' ) ) {
	/**
	 * Get the shared PHP-DI container.
	 */
	function bs_container(): Container {
		return ContainerFactory::build();
	}
}

if ( ! function_exists( 'bs_boot_hook_subscribers' ) ) {
	/**
	 * Boot the hook registry — invoked once from functions.php.
	 *
	 * @return int Number of hook bindings registered.
	 */
	function bs_boot_hook_subscribers(): int {
		/** @var HookRegistry $registry */
		$registry = bs_container()->get( HookRegistry::class );
		return $registry->register_all();
	}
}
