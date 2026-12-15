<?php
/**
 * Blazing Sun WP_Object_Cache drop-in (Docker image copy).
 *
 * This file is mirrored into wp-content/object-cache.php at container
 * startup so the tiered APCu + Redis cache works inside the WordPress
 * runtime. The drop-in is intentionally a thin loader; the cache
 * implementation lives in the theme for source-control + testability.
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
