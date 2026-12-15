<?php
/**
 * Makes the web server answer from the static HTML cache.
 *
 * Shared hosting gives no access to the server configuration, so two
 * things are installed, and whichever the host supports takes effect:
 *  1. A rewrite block at the top of .htaccess (Apache / LiteSpeed): the
 *     HTML file is sent by the web server, PHP does not start at all.
 *  2. The wp-content/advanced-cache.php drop-in: PHP starts, but the page
 *     is sent before WordPress loads. Needs WP_CACHE = true in wp-config.php.
 *
 * @package BlazingSun
 */

declare(strict_types=1);

namespace BlazingSun\Optimization;

final class StaticCacheInstaller {

	private const BEGIN = '# BEGIN BS Static Cache';

	private const END = '# END BS Static Cache';

	private const DROP_IN_MARK = 'BS Static Cache drop-in';

	/**
	 * @return array{htaccess: bool, drop_in: bool, wp_cache: bool}
	 */
	public static function install(): array {
		$htaccess = self::htaccess_path();
		if ( is_file( $htaccess ) && wp_is_writable( $htaccess ) ) {
			self::write( $htaccess, self::with_block( (string) file_get_contents( $htaccess ), self::rules() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local .htaccess.
		}
		$drop_in = WP_CONTENT_DIR . '/advanced-cache.php';
		if ( ! is_file( $drop_in ) || self::is_our_drop_in( $drop_in ) ) {
			self::write( $drop_in, self::drop_in_code() );
		}
		return self::status();
	}

	public static function uninstall(): void {
		$htaccess = self::htaccess_path();
		if ( is_file( $htaccess ) && wp_is_writable( $htaccess ) ) {
			self::write( $htaccess, self::with_block( (string) file_get_contents( $htaccess ), '' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local .htaccess.
		}
		$drop_in = WP_CONTENT_DIR . '/advanced-cache.php';
		if ( self::is_our_drop_in( $drop_in ) ) {
			wp_delete_file( $drop_in );
		}
	}

	/**
	 * @return array{htaccess: bool, drop_in: bool, wp_cache: bool}
	 */
	public static function status(): array {
		$htaccess = self::htaccess_path();
		return array(
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local .htaccess.
			'htaccess' => is_file( $htaccess ) && str_contains( (string) file_get_contents( $htaccess ), self::BEGIN ),
			'drop_in'  => self::is_our_drop_in( WP_CONTENT_DIR . '/advanced-cache.php' ),
			'wp_cache' => defined( 'WP_CACHE' ) && WP_CACHE,
		);
	}

	/**
	 * Put $rules in front of everything else (WordPress's own block ends with
	 * a catch-all, so ours must come first). Empty $rules removes the block.
	 */
	public static function with_block( string $htaccess, string $rules ): string {
		$pattern = '/' . preg_quote( self::BEGIN, '/' ) . '.*?' . preg_quote( self::END, '/' ) . '\s*/s';
		$rest    = ltrim( (string) preg_replace( $pattern, '', $htaccess ) );
		return '' === $rules ? $rest : self::BEGIN . "\n" . $rules . "\n" . self::END . "\n\n" . $rest;
	}

	/**
	 * Same conditions as bs_static_cache_lookup(): anonymous GET/HEAD, no
	 * query string, never the admin, and only when the HTML file exists.
	 *
	 * @param string $cache_url_path Cache folder as a URL path, e.g. /wp-content/cache/bs-static.
	 */
	public static function rules( string $cache_url_path = '' ): string {
		$path = '' !== $cache_url_path ? $cache_url_path : (string) wp_parse_url( content_url( 'cache/bs-static' ), PHP_URL_PATH );
		return implode(
			"\n",
			array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$',
				'RewriteCond %{QUERY_STRING} ^$',
				'RewriteCond %{HTTP_COOKIE} !(wordpress_logged_in_|wp-postpass_|comment_author_) [NC]',
				'RewriteCond %{REQUEST_URI} !^/+(wp-admin|wp-json|wp-login\.php|wp-content|wp-includes) [NC]',
				'RewriteCond %{REQUEST_URI} !\.[^/]*$',
				'RewriteCond %{DOCUMENT_ROOT}' . $path . '%{REQUEST_URI}/index.html -f',
				'RewriteRule ^ ' . $path . '%{REQUEST_URI}/index.html [L]',
				'</IfModule>',
				'<IfModule mod_headers.c>',
				'<FilesMatch "^index\.html$">',
				'Header set X-Cache-Status "HIT"',
				'Header set Cache-Control "public, max-age=300, stale-while-revalidate=86400"',
				'</FilesMatch>',
				'</IfModule>',
			)
		);
	}

	private static function drop_in_code(): string {
		return "<?php\n/**\n * " . self::DROP_IN_MARK . " — installed by the Blazing Sun theme (Optimization → Page Cache).\n"
			. " * Sends a cached HTML page before WordPress loads. Safe to delete.\n */\n\n"
			. "\$bs_static_serve = __DIR__ . '/themes/blazing-sun/includes/Optimization/static-cache-serve.php';\n"
			. "if ( is_readable( \$bs_static_serve ) ) {\n\trequire_once \$bs_static_serve;\n\tbs_static_cache_serve( __DIR__ . '/cache/bs-static' );\n}\n";
	}

	private static function is_our_drop_in( string $file ): bool {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local drop-in file.
		return is_file( $file ) && str_contains( (string) file_get_contents( $file ), self::DROP_IN_MARK );
	}

	private static function htaccess_path(): string {
		return ABSPATH . '.htaccess';
	}

	private static function write( string $file, string $contents ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- server files next to WordPress; WP_Filesystem may need FTP credentials here.
		if ( false === file_put_contents( $file, $contents, LOCK_EX ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- a failed install must leave a trace.
			error_log( '[bs-static-cache] Could not write ' . $file );
		}
	}
}
