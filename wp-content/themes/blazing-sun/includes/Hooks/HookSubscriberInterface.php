<?php
/**
 * HookSubscriberInterface — declarative WordPress hook registration.
 *
 * @package BlazingSun\Hooks
 */

declare(strict_types=1);

namespace BlazingSun\Hooks;

/**
 * Implementing classes declare their WP hook bindings as data, not as
 * `add_action`/`add_filter` calls. The HookRegistry resolves every
 * implementation from the container at boot and registers them with
 * WordPress. Classes never touch the WP hook API directly.
 *
 * Return shape:
 *
 *   [
 *     'hook_name'        => 'method_name',
 *     'other_hook_name'  => ['method_name', priority, accepted_args],
 *     'multi_hook_name'  => [
 *         ['method_one'],
 *         ['method_two', 20, 2],
 *     ],
 *   ]
 *
 * Examples:
 *   - Simple:    'wp_head' => 'output'
 *   - Priority:  'init' => ['register_routes', 5]
 *   - Full:      'save_post' => ['on_save', 10, 3]
 *   - Multiple:  'init' => [['register'], ['warm_cache', 99]]
 */
interface HookSubscriberInterface {

	/**
	 * Map of WordPress hook name => callback definition.
	 *
	 * @return array<string, string|array{0:string,1?:int,2?:int}|array<int, array{0:string,1?:int,2?:int}>>
	 */
	public function get_subscribed_hooks(): array;
}
