<?php
/**
 * Blazing Sun WP_Object_Cache drop-in.
 *
 * Boots the BlazingSun\Cache\TieredObjectCache (APCu L1 + Redis L2)
 * via the theme autoloader, then registers the global wp_cache_*()
 * function shims. The actual cache logic lives in the theme so the
 * single drop-in stays a thin loader.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

( static function (): void {
	$autoload = __DIR__ . '/themes/blazing-sun/vendor/autoload.php';
	$shims    = __DIR__ . '/themes/blazing-sun/includes/Cache/wp-cache-shims.php';

	if ( ! is_readable( $autoload ) || ! is_readable( $shims ) ) {
		return; // Theme not installed; WP's built-in non-persistent cache will be used.
	}

	require_once $autoload;
	require_once $shims;
} )();
