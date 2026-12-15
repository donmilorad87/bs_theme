<?php
/**
 * ModuleScriptTagFilter — rewrites a whitelisted set of theme script
 * tags to `type="module"` so the browser loads them as ES modules.
 *
 * @package BlazingSun\Theme\Asset
 */

declare(strict_types=1);

namespace BlazingSun\Theme\Asset;

use BlazingSun\Hooks\HookSubscriberInterface;

final class ModuleScriptTagFilter implements HookSubscriberInterface {

	private const MODULE_HANDLES = array(
		'blazing-sun-admin-js',
		'blazing-sun-app-js',
		'blazing-sun-share-js',
		'blazing-sun-auth-js',
		'blazing-sun-profile-js',
		'blazing-sunizer-controls',
		'blazing-sun-customizer',
		'bs-widget-language-filter',
	);

	public function get_subscribed_hooks(): array {
		return array(
			'script_loader_tag' => array( 'add_module_type', 10, 3 ),
		);
	}

	public function add_module_type( mixed $tag, mixed $handle, mixed $src ): string {
		$tag    = (string) $tag;
		$handle = (string) $handle;
		if ( ! in_array( $handle, self::MODULE_HANDLES, true ) ) {
			return $tag;
		}
		$tag = (string) preg_replace( '/\s+type\s*=\s*["\'][^"\']*["\']/', '', $tag, 1 );
		return str_replace( '<script ', '<script type="module" ', $tag );
	}
}
