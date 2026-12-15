<?php
/**
 * Static HTML cache — the part that answers a request without WordPress.
 *
 * Loaded by the wp-content/advanced-cache.php drop-in, which WordPress runs
 * before it loads plugins, the theme or the database. No WordPress function
 * is available here. The same rules are mirrored in the .htaccess block
 * (StaticCacheInstaller) and in docker/nginx/default.conf.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

/**
 * Path below the cache folder for a request URI, or '' when that request
 * must never be cached or served from the cache.
 *
 * @param string $request_uri Raw REQUEST_URI (may contain a query string).
 */
function bs_static_cache_relative_path( string $request_uri ): string {
	if ( str_contains( $request_uri, '?' ) ) {
		return '';
	}
	/* Web servers match the decoded path, so files are stored under the decoded path too. */
	$path = rawurldecode( $request_uri );
	if ( strlen( $path ) > 240 || 1 === preg_match( '#\.\.|[\x00-\x1f\\\\]|^/+(wp-admin|wp-json|wp-login\.php|wp-content|wp-includes)(/|$)#i', $path ) ) {
		return '';
	}
	/* A dot in the last segment is a file (robots.txt, sitemap.xml, feed.xml), not a page. */
	if ( str_contains( basename( $path ), '.' ) ) {
		return '';
	}
	return trim( $path, '/' );
}

/**
 * May this visitor get (and fill) the shared cache? Only anonymous GET/HEAD.
 *
 * @param array<string, mixed> $server  $_SERVER.
 * @param array<string, mixed> $cookies $_COOKIE.
 */
function bs_static_cache_is_anonymous_read( array $server, array $cookies ): bool {
	if ( ! in_array( $server['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
		return false;
	}
	foreach ( array_keys( $cookies ) as $name ) {
		if ( 1 === preg_match( '/^(wordpress_logged_in_|wp-postpass_|comment_author_)/', (string) $name ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Cached file for this request, or '' when there is none.
 *
 * @param array<string, mixed> $server  $_SERVER.
 * @param array<string, mixed> $cookies $_COOKIE.
 */
function bs_static_cache_lookup( array $server, array $cookies, string $cache_dir ): string {
	$uri = (string) ( $server['REQUEST_URI'] ?? '' );
	if ( '' === $uri || ! bs_static_cache_is_anonymous_read( $server, $cookies ) ) {
		return '';
	}
	$relative = bs_static_cache_relative_path( $uri );
	if ( '' === $relative && '/' !== rtrim( $uri, '/' ) . '/' ) {
		return '';
	}
	$file = rtrim( $cache_dir, '/' ) . '/' . ( '' === $relative ? '' : $relative . '/' ) . 'index.html';
	return is_file( $file ) ? $file : '';
}

/**
 * Send the cached page and stop, or return so WordPress handles the request.
 */
function bs_static_cache_serve( string $cache_dir ): void {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- read-only lookup; the path is validated in bs_static_cache_relative_path().
	$file = bs_static_cache_lookup( $_SERVER, $_COOKIE, $cache_dir );
	if ( '' === $file || headers_sent() ) {
		return;
	}
	header( 'Content-Type: text/html; charset=UTF-8' );
	header( 'Cache-Control: public, max-age=300, stale-while-revalidate=86400' );
	header( 'X-Cache-Status: HIT' );
	header( 'Content-Length: ' . (string) filesize( $file ) );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with a literal only.
	if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- WP_Filesystem does not exist this early.
	}
	exit;
}
